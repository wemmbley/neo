<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

use Closure;
use Neo\Foundation\Runtime\Loop\StreamLoop;

/**
 * Одно клиентское соединение сокет-сервера: разбор запросов, очередь записи, ответы.
 *
 * Обработчик запроса получает это соединение и отвечает одним из способов:
 *
 *   $conn->respond(200, ['Content-Type' => 'text/plain'], 'ok');     // обычный ответ
 *   $conn->startStream(200, ['Content-Type' => 'text/event-stream']); // потоковый (SSE и т.п.)
 *   $conn->write("data: 1\n\n"); ...; $conn->end();
 *
 * Запись неблокирующая: что не влезло в сокет, ждёт в очереди и дописывается циклом событий.
 * Для синхронного приложения (HttpKernel выполняет запрос целиком) есть writeBlocking().
 */
final class Connection
{
    private const array REASONS = [
        100 => 'Continue', 200 => 'OK', 201 => 'Created', 202 => 'Accepted', 204 => 'No Content',
        206 => 'Partial Content', 301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other',
        304 => 'Not Modified', 307 => 'Temporary Redirect', 308 => 'Permanent Redirect',
        400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 408 => 'Request Timeout', 411 => 'Length Required',
        413 => 'Content Too Large', 414 => 'URI Too Long', 422 => 'Unprocessable Content',
        429 => 'Too Many Requests', 431 => 'Request Header Fields Too Large',
        500 => 'Internal Server Error', 501 => 'Not Implemented', 503 => 'Service Unavailable',
        504 => 'Gateway Timeout', 505 => 'HTTP Version Not Supported',
    ];

    public readonly HttpParser $parser;

    public float $lastActivity;

    /** Когда пришёл первый байт текущего (ещё не разобранного) запроса: для общего срока на запрос. */
    public float $pendingSince = 0.0;

    /** @var list<string|array{fh: resource, left: int}> */
    private array $queue = [];

    private bool $closed = false;

    private bool $busy = false;

    private bool $responded = false;

    private bool $streaming = false;

    private bool $chunked = false;

    private bool $closeAfterWrite = false;

    private bool $keepAlive = true;

    private bool $head = false;

    private int $status = 0;

    private string $version = '1.1';

    /** @var list<Closure(): void> */
    private array $closeHandlers = [];

    private static string $dateCache = '';

    private static int $dateAt = 0;

    /**
     * @param resource $stream
     * @param Closure(self): void $onClosed сообщает серверу, что соединение закрыто
     */
    public function __construct(
        private $stream,
        private readonly StreamLoop $loop,
        public readonly string $remoteAddress,
        public readonly int $remotePort,
        int $maxBody,
        private readonly Closure $onClosed,
        private readonly string $serverName = 'Neo',
    ) {
        $this->parser = new HttpParser($maxBody);
        $this->lastActivity = microtime(true);
    }

    public function id(): int
    {
        return (int) $this->stream;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function isBusy(): bool
    {
        return $this->busy;
    }

    public function isStreaming(): bool
    {
        return $this->streaming;
    }

    public function hasResponded(): bool
    {
        return $this->responded;
    }

    /** Статус последнего ответа (0, пока ответа не было): для access-лога. */
    public function status(): int
    {
        return $this->status;
    }

    /** Байт в очереди записи: по нему сервер отключает медленных читателей потока. */
    public function pendingBytes(): int
    {
        $bytes = 0;

        foreach ($this->queue as $item) {
            $bytes += is_string($item) ? strlen($item) : $item['left'];
        }

        return $bytes;
    }

    /** @param Closure(): void $handler */
    public function onClose(Closure $handler): void
    {
        $this->closeHandlers[] = $handler;
    }

    /** Сервер начинает обработку запроса. @internal */
    public function begin(ParsedRequest $request): void
    {
        $this->busy = true;
        $this->responded = false;
        $this->streaming = false;
        $this->keepAlive = $request->keepAlive;
        $this->version = $request->version;
        $this->head = $request->method === 'HEAD';
    }

    /**
     * Обычный ответ целиком.
     *
     * @param array<string, string|list<string>> $headers
     */
    public function respond(int $status, array $headers = [], string $body = ''): void
    {
        if ($this->closed || $this->responded) {
            return;
        }

        $this->responded = true;
        $this->status = $status;
        $noBody = $status < 200 || $status === 204 || $status === 304;

        $head = $this->statusLine($status) . $this->headerLines($headers, !$noBody ? strlen($body) : null);

        $this->enqueue($head . "\r\n" . ($noBody || $this->head ? '' : $body));
        $this->finishResponse();
    }

    /** Как {@see respond()}, но тело отдаётся из файла кусками, без загрузки в память. */
    public function respondFile(int $status, array $headers, string $path, int $length): void
    {
        if ($this->closed || $this->responded) {
            return;
        }

        $this->responded = true;
        $this->status = $status;
        $this->enqueue($this->statusLine($status) . $this->headerLines($headers, $length) . "\r\n");

        if (!$this->head && $length > 0 && ($fh = @fopen($path, 'rb')) !== false) {
            $this->queue[] = ['fh' => $fh, 'left' => $length];
        }

        $this->finishResponse();
    }

    /**
     * Начинает потоковый ответ: после него вызывайте write() и end().
     *
     * @param array<string, string|list<string>> $headers
     */
    public function startStream(int $status, array $headers = []): void
    {
        if ($this->closed || $this->responded) {
            return;
        }

        $this->responded = true;
        $this->status = $status;
        $this->streaming = true;
        $this->chunked = $this->version === '1.1';

        if ($this->chunked) {
            $headers['Transfer-Encoding'] = 'chunked';
        } else {
            $this->keepAlive = false; # HTTP/1.0: конец тела обозначается закрытием соединения
        }

        $this->enqueue($this->statusLine($status) . $this->headerLines($headers, null) . "\r\n");
    }

    public function write(string $chunk): void
    {
        if ($this->closed || !$this->streaming || $chunk === '') {
            return;
        }

        $this->enqueue($this->chunked ? dechex(strlen($chunk)) . "\r\n" . $chunk . "\r\n" : $chunk);
    }

    public function end(): void
    {
        if ($this->closed || !$this->streaming) {
            return;
        }

        if ($this->chunked) {
            $this->enqueue("0\r\n\r\n");
        }

        $this->streaming = false;
        $this->finishResponse();
    }

    /** Ответ на ошибку протокола и закрытие соединения. */
    public function fail(int $status): void
    {
        $this->keepAlive = false;
        $this->responded = false;
        $this->head = false;
        $this->respond($status, ['Content-Type' => 'text/plain; charset=utf-8'], $status . ' ' . (self::REASONS[$status] ?? 'Error') . "\n");
    }

    /** Сырые байты без разметки HTTP (например, `100 Continue`). */
    public function writeRaw(string $bytes): void
    {
        $this->enqueue($bytes);
    }

    /**
     * Записывает данные синхронно, дожидаясь клиента. Для синхронного приложения: ответ формируется
     * прямо внутри обработчика, который всё равно блокирует процесс, поэтому ждать запись не страшно.
     */
    public function writeBlocking(string $bytes, float $timeout = 30.0): bool
    {
        if ($this->closed) {
            return false;
        }

        @stream_set_blocking($this->stream, true);
        @stream_set_timeout($this->stream, (int) $timeout);

        try {
            if (!$this->flushQueueBlocking()) {
                return false;
            }

            $length = strlen($bytes);
            $written = 0;

            while ($written < $length) {
                $n = @fwrite($this->stream, $written === 0 ? $bytes : substr($bytes, $written));

                if ($n === false || $n === 0) {
                    $this->close();

                    return false;
                }

                $written += $n;
            }

            return true;
        } finally {
            if (!$this->closed) {
                @stream_set_blocking($this->stream, false);
            }
        }
    }

    /** Кусок потокового ответа с ожиданием клиента (для синхронного приложения). */
    public function writeChunkBlocking(string $chunk): bool
    {
        if ($this->closed || !$this->streaming || $chunk === '') {
            return !$this->closed;
        }

        return $this->writeBlocking($this->chunked ? dechex(strlen($chunk)) . "\r\n" . $chunk . "\r\n" : $chunk);
    }

    /** Читает доступные байты в парсер. Возвращает false, если клиент закрыл соединение. @internal */
    public function readAvailable(): bool
    {
        $data = @fread($this->stream, 65536);

        if ($data === false || ($data === '' && (feof($this->stream) || !is_resource($this->stream)))) {
            return false;
        }

        if ($data !== '') {
            $this->lastActivity = microtime(true);

            if ($this->parser->buffered() === 0) {
                $this->pendingSince = $this->lastActivity;
            }

            $this->parser->feed($data);
        }

        return true;
    }

    public function flush(): void
    {
        if ($this->closed) {
            return;
        }

        while ($this->queue !== []) {
            $item = &$this->queue[0];

            if (is_array($item)) {
                $data = $item['left'] > 0 ? (string) fread($item['fh'], min(65536, $item['left'])) : '';

                if ($data === '') {
                    fclose($item['fh']);
                    unset($item);
                    array_shift($this->queue);

                    continue;
                }

                $n = @fwrite($this->stream, $data);

                if ($n === false) {
                    $this->close();

                    return;
                }

                if ($n < strlen($data)) {
                    # Недописанное вернём в файл: сдвигаем позицию назад на непринятый остаток.
                    fseek($item['fh'], -(strlen($data) - $n), SEEK_CUR);
                }

                $item['left'] -= $n;

                if ($n < strlen($data) || $n === 0) {
                    $this->loop->onWritable($this->stream, fn () => $this->flush());

                    return;
                }

                continue;
            }

            $n = @fwrite($this->stream, $item);

            if ($n === false) {
                $this->close();

                return;
            }

            if ($n < strlen($item)) {
                $item = substr($item, $n);
                $this->loop->onWritable($this->stream, fn () => $this->flush());

                return;
            }

            unset($item);
            array_shift($this->queue);
        }

        $this->loop->offWritable($this->stream);

        if ($this->closeAfterWrite) {
            $this->close();
        }
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;
        $this->loop->forget($this->stream);

        foreach ($this->queue as $item) {
            if (is_array($item) && is_resource($item['fh'])) {
                fclose($item['fh']);
            }
        }

        $this->queue = [];

        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }

        foreach ($this->closeHandlers as $handler) {
            $handler();
        }

        $this->closeHandlers = [];
        ($this->onClosed)($this);
    }

    private function finishResponse(): void
    {
        $this->busy = false;

        if (!$this->keepAlive) {
            $this->closeAfterWrite = true;
        }

        $this->lastActivity = microtime(true);
        $this->flush();
    }

    private function enqueue(string $bytes): void
    {
        if ($this->closed || $bytes === '') {
            return;
        }

        $this->queue[] = $bytes;

        # Сразу пробуем отправить: в обычном случае ответ уходит одним вызовом без ожидания цикла.
        $this->flush();
    }

    private function flushQueueBlocking(): bool
    {
        while ($this->queue !== []) {
            $item = array_shift($this->queue);

            if (is_array($item)) {
                while ($item['left'] > 0) {
                    $data = (string) fread($item['fh'], min(65536, $item['left']));

                    if ($data === '') {
                        break;
                    }

                    $item['left'] -= strlen($data);

                    if (!$this->writeAllBlocking($data)) {
                        fclose($item['fh']);

                        return false;
                    }
                }

                fclose($item['fh']);

                continue;
            }

            if (!$this->writeAllBlocking($item)) {
                return false;
            }
        }

        $this->loop->offWritable($this->stream);

        return true;
    }

    private function writeAllBlocking(string $bytes): bool
    {
        $length = strlen($bytes);
        $written = 0;

        while ($written < $length) {
            $n = @fwrite($this->stream, $written === 0 ? $bytes : substr($bytes, $written));

            if ($n === false || $n === 0) {
                $this->close();

                return false;
            }

            $written += $n;
        }

        return true;
    }

    private function statusLine(int $status): string
    {
        return 'HTTP/' . $this->version . ' ' . $status . ' ' . (self::REASONS[$status] ?? 'Status') . "\r\n";
    }

    /**
     * @param array<string, string|list<string>> $headers
     * @param int|null $length значение Content-Length; null: не добавлять
     */
    private function headerLines(array $headers, ?int $length): string
    {
        $lines = '';
        $has = [];

        foreach ($headers as $name => $values) {
            $lower = strtolower((string) $name);

            if (in_array($lower, ['content-length', 'connection', 'transfer-encoding'], true) && !($lower === 'transfer-encoding' && $this->streaming)) {
                continue;
            }

            $has[$lower] = true;

            foreach ((array) $values as $value) {
                $value = str_replace(["\r", "\n"], ' ', (string) $value);
                $lines .= $name . ': ' . $value . "\r\n";
            }
        }

        if ($length !== null) {
            $lines .= 'Content-Length: ' . $length . "\r\n";
        }

        if (!isset($has['date'])) {
            $lines .= 'Date: ' . self::date() . "\r\n";
        }

        if (!isset($has['server'])) {
            $lines .= 'Server: ' . $this->serverName . "\r\n";
        }

        $lines .= 'Connection: ' . ($this->keepAlive ? 'keep-alive' : 'close') . "\r\n";

        return $lines;
    }

    private static function date(): string
    {
        $now = time();

        if ($now !== self::$dateAt) {
            self::$dateAt = $now;
            self::$dateCache = gmdate('D, d M Y H:i:s', $now) . ' GMT';
        }

        return self::$dateCache;
    }
}
