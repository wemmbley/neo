<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

/**
 * Инкрементальный разбор HTTP/1.0 и 1.1 запросов из потока байтов (в том числе pipelining).
 *
 *   $parser->feed($bytes);
 *   while (($result = $parser->parse()) !== null) { ... }   // ParsedRequest или int (HTTP-статус ошибки)
 *
 * Поддерживается тело по Content-Length и Transfer-Encoding: chunked. Двусмысленные запросы
 * (одновременно Content-Length и chunked, разные Content-Length, управляющие символы в заголовках)
 * отклоняются как 400: это защита от request smuggling.
 */
final class HttpParser
{
    public const int MAX_HEADER_BYTES = 65536;

    private string $buffer = '';

    private bool $continueSent = false;

    public function __construct(private readonly int $maxBody = 16 * 1024 * 1024) {}

    public function feed(string $data): void
    {
        $this->buffer .= $data;
    }

    /** Сколько байт ещё лежит в буфере (начало следующего запроса или недочитанный текущий). */
    public function buffered(): int
    {
        return strlen($this->buffer);
    }

    /** Надо ли отправить клиенту «100 Continue»: заголовки получены, клиент ждёт разрешения слать тело. */
    public function wantsContinue(): bool
    {
        if ($this->continueSent) {
            return false;
        }

        $end = strpos($this->buffer, "\r\n\r\n");

        if ($end === false) {
            return false;
        }

        if (stripos(substr($this->buffer, 0, $end), "\r\nexpect: 100-continue") === false) {
            return false;
        }

        $this->continueSent = true;

        return true;
    }

    /** @return ParsedRequest|int|null null: нужно больше данных; int: статус ошибки, соединение надо закрыть */
    public function parse(): ParsedRequest|int|null
    {
        # RFC 9112: перед строкой запроса допускаются пустые строки.
        $this->buffer = ltrim($this->buffer, "\r\n");

        if ($this->buffer === '') {
            return null;
        }

        $end = strpos($this->buffer, "\r\n\r\n");

        if ($end === false) {
            return strlen($this->buffer) > self::MAX_HEADER_BYTES ? 431 : null;
        }

        if ($end > self::MAX_HEADER_BYTES) {
            return 431;
        }

        $lines = explode("\r\n", substr($this->buffer, 0, $end));
        $requestLine = array_shift($lines);

        if (preg_match('#^([A-Z]{1,20}) (\S+) HTTP/(\d\.\d)$#', $requestLine, $m) !== 1) {
            return 400;
        }

        [, $method, $target, $version] = $m;

        if ($version !== '1.1' && $version !== '1.0') {
            return 505;
        }

        $headers = [];

        foreach ($lines as $line) {
            $colon = strpos($line, ':');

            if ($colon === false || $colon === 0 || preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/', substr($line, 0, $colon)) !== 1) {
                return 400;
            }

            # Как nginx: заголовки с «_» в имени игнорируем. Иначе `X_Forwarded_For` совпал бы с `X-Forwarded-For` после
            # перевода имён в HTTP_*, и клиент мог бы подменить свой IP.
            if (str_contains($line, '_') && str_contains(substr($line, 0, $colon), '_')) {
                continue;
            }

            $value = trim(substr($line, $colon + 1), " \t");

            if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 1) {
                return 400;
            }

            $name = strtolower(substr($line, 0, $colon));

            if (isset($headers[$name])) {
                if ($name === 'content-length' && $headers[$name] !== $value) {
                    return 400;
                }

                $headers[$name] .= ($name === 'cookie' ? '; ' : ', ') . $value;
            } else {
                $headers[$name] = $value;
            }
        }

        $bodyStart = $end + 4;
        $transfer = strtolower($headers['transfer-encoding'] ?? '');

        if ($transfer !== '' && isset($headers['content-length'])) {
            return 400;
        }

        if ($transfer !== '') {
            if ($transfer !== 'chunked') {
                return 501;
            }

            $decoded = $this->decodeChunked($bodyStart);

            if (!is_array($decoded)) {
                return $decoded; # null: ждём остаток, int: ошибка
            }

            [$body, $consumed] = $decoded;
        } else {
            $length = 0;

            if (isset($headers['content-length'])) {
                if (preg_match('/^\d{1,12}$/', $headers['content-length']) !== 1) {
                    return 400;
                }

                $length = (int) $headers['content-length'];
            }

            if ($length > $this->maxBody) {
                return 413;
            }

            if (strlen($this->buffer) < $bodyStart + $length) {
                return null;
            }

            $body = $length > 0 ? substr($this->buffer, $bodyStart, $length) : '';
            $consumed = $bodyStart + $length;
        }

        $this->buffer = (string) substr($this->buffer, $consumed);
        $this->continueSent = false;

        $connection = strtolower($headers['connection'] ?? '');
        $keepAlive = $version === '1.1'
            ? !str_contains($connection, 'close')
            : str_contains($connection, 'keep-alive');

        # Абсолютная форма (proxy): http://host/path?query.
        $uri = $target;

        if (preg_match('#^https?://[^/]+(/.*)?$#i', $target, $abs) === 1) {
            $uri = $abs[1] ?? '/';
        }

        $question = strpos($uri, '?');
        $path = $question === false ? $uri : substr($uri, 0, $question);
        $query = $question === false ? '' : substr($uri, $question + 1);

        if ($path === '' || ($path[0] !== '/' && $target !== '*')) {
            return 400;
        }

        return new ParsedRequest($method, $target, $path, $query, $version, $headers, $body, $keepAlive);
    }

    /** @return array{0: string, 1: int}|int|null [тело, сколько байт буфера занято] */
    private function decodeChunked(int $offset): array|int|null
    {
        $body = '';
        $position = $offset;
        $total = strlen($this->buffer);

        while (true) {
            $lineEnd = strpos($this->buffer, "\r\n", $position);

            if ($lineEnd === false) {
                return $total - $offset > $this->maxBody + 1024 ? 413 : null;
            }

            $sizeText = trim((string) strtok(substr($this->buffer, $position, $lineEnd - $position), ';'));

            if ($sizeText === '' || preg_match('/^[0-9a-fA-F]{1,8}$/', $sizeText) !== 1) {
                return 400;
            }

            $size = (int) hexdec($sizeText);
            $position = $lineEnd + 2;

            if ($size === 0) {
                # Хвостовые заголовки (trailers) пропускаем: либо сразу пустая строка, либо блок до пустой строки.
                if (substr($this->buffer, $position, 2) === "\r\n") {
                    return [$body, $position + 2];
                }

                $trailerEnd = strpos($this->buffer, "\r\n\r\n", $position);

                if ($trailerEnd === false) {
                    # Бесконечные «трейлеры» не должны раздувать буфер.
                    return strlen($this->buffer) - $position > 8192 ? 400 : null;
                }

                return [$body, $trailerEnd + 4];
            }

            if (strlen($body) + $size > $this->maxBody) {
                return 413;
            }

            if ($total < $position + $size + 2) {
                return null;
            }

            $body .= substr($this->buffer, $position, $size);
            $position += $size;

            if (substr($this->buffer, $position, 2) !== "\r\n") {
                return 400;
            }

            $position += 2;
        }
    }
}
