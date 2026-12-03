<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

use Closure;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Http\Server\ServerContract;
use RuntimeException;
use Throwable;

/**
 * Универсальный HTTP/1.1 сервер на сокетах PHP: без Swoole, без расширений, на Linux и Windows.
 *
 * Сервер не знает про приложение: он принимает соединения, разбирает запросы и отдаёт их обработчику.
 * Им пользуются и `php cli serve` (обработчик = HttpKernel), и демон мониторинга (дашборд + SSE).
 *
 *   $server = new SocketServer($loop, fn (ParsedRequest $r, Connection $c) => $c->respond(200, [], 'ok'), [
 *       'host' => '127.0.0.1', 'port' => 8000,
 *   ]);
 *   $server->listen();   // привязывает порт и регистрирует его в цикле
 *   $loop->run();
 *
 * Обработчик должен либо ответить (respond), либо начать поток (startStream) до возврата.
 */
final class SocketServer implements ServerContract
{
    /** @var array<int, Connection> */
    private array $connections = [];

    /** @var resource|null */
    private $socket = null;

    private int $timerId = 0;

    /** @var array<string, mixed> */
    private array $options;

    private ?Closure $onError = null;

    /**
     * @param Closure(ParsedRequest, Connection): void $handler
     * @param array{host?: string, port?: int, max_body?: int, max_connections?: int, keepalive_timeout?: float, header_timeout?: float, request_deadline?: float, backlog?: int, name?: string} $options
     */
    public function __construct(
        private readonly StreamLoop $loop,
        private readonly Closure $handler,
        array $options = [],
    ) {
        $this->options = $options + [
            'host' => '127.0.0.1',
            'port' => 8000,
            'max_body' => 16 * 1024 * 1024,
            'max_connections' => 1024,
            'keepalive_timeout' => 5.0,
            'header_timeout' => 10.0,
            'request_deadline' => 60.0,
            'backlog' => 511,
            'name' => 'Neo',
        ];
    }

    /** Коллбек для ошибок обработчика (по умолчанию ошибки молча превращаются в 500). @param Closure(Throwable): void $callback */
    public function onError(Closure $callback): void
    {
        $this->onError = $callback;
    }

    public function address(): string
    {
        return $this->options['host'] . ':' . $this->options['port'];
    }

    /** Порт, который реально занят (полезно, если просили порт 0). */
    public function port(): int
    {
        if ($this->socket !== null) {
            $name = (string) stream_socket_get_name($this->socket, false);
            $pos = strrpos($name, ':');

            if ($pos !== false) {
                return (int) substr($name, $pos + 1);
            }
        }

        return (int) $this->options['port'];
    }

    /** Привязывает порт и подписывает его на цикл, но цикл не запускает. */
    public function listen(): void
    {
        $context = stream_context_create(['socket' => ['backlog' => (int) $this->options['backlog']]]);
        $host = (string) $this->options['host'];
        $address = (str_contains($host, ':') && $host[0] !== '[' ? '[' . $host . ']' : $host) . ':' . $this->options['port'];

        $socket = @stream_socket_server('tcp://' . $address, $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

        if ($socket === false) {
            throw new RuntimeException('Не удалось занять ' . $address . ': ' . $error . ' (' . $errno . ')');
        }

        $this->adopt($socket);
    }

    /**
     * Принимает уже слушающий сокет: так делают воркеры после fork(), разделяя один порт.
     *
     * @param resource $socket
     */
    public function adopt($socket): void
    {
        stream_set_blocking($socket, false);
        $this->socket = $socket;
        $this->loop->onReadable($socket, fn () => $this->accept());
        $this->timerId = $this->loop->every(1.0, fn () => $this->sweep());
    }

    /** ServerContract: занять порт и крутить цикл, пока не вызовут stop(). */
    public function start(): void
    {
        if ($this->socket === null) {
            $this->listen();
        }

        $this->loop->run();
    }

    public function stop(): void
    {
        if ($this->timerId !== 0) {
            $this->loop->cancel($this->timerId);
            $this->timerId = 0;
        }

        foreach ($this->connections as $connection) {
            $connection->close();
        }

        if ($this->socket !== null) {
            $this->loop->forget($this->socket);
            @fclose($this->socket);
            $this->socket = null;
        }

        $this->loop->stop();
    }

    public function connectionCount(): int
    {
        return count($this->connections);
    }

    private function accept(): void
    {
        for ($i = 0; $i < 64; $i++) {
            $client = @stream_socket_accept($this->socket, 0, $peer);

            if ($client === false) {
                return;
            }

            if (count($this->connections) >= (int) $this->options['max_connections']) {
                @fwrite($client, "HTTP/1.1 503 Service Unavailable\r\nConnection: close\r\nContent-Length: 0\r\n\r\n");
                @fclose($client);

                continue;
            }

            stream_set_blocking($client, false);

            $colon = strrpos((string) $peer, ':');
            $address = $colon === false ? (string) $peer : substr((string) $peer, 0, $colon);
            $port = $colon === false ? 0 : (int) substr((string) $peer, $colon + 1);

            $connection = new Connection(
                $client,
                $this->loop,
                trim($address, '[]'),
                $port,
                (int) $this->options['max_body'],
                function (Connection $closed): void {
                    unset($this->connections[$closed->id()]);
                },
                (string) $this->options['name'],
            );

            $this->connections[$connection->id()] = $connection;
            $this->loop->onReadable($client, fn () => $this->onReadable($connection));
        }
    }

    private function onReadable(Connection $connection): void
    {
        if (!$connection->readAvailable()) {
            $connection->close();

            return;
        }

        $this->process($connection);
    }

    private function process(Connection $connection): void
    {
        # Пока идёт потоковый ответ или предыдущий запрос не завершён, следующий не разбираем: байты ждут в парсере.
        while (!$connection->isBusy() && !$connection->isClosed() && !$connection->isStreaming()) {
            $result = $connection->parser->parse();

            if ($result === null) {
                if ($connection->parser->wantsContinue()) {
                    $connection->writeRaw("HTTP/1.1 100 Continue\r\n\r\n");
                }

                return;
            }

            if (is_int($result)) {
                $connection->fail($result);

                return;
            }

            $connection->begin($result);

            try {
                ($this->handler)($result, $connection);
            } catch (Throwable $e) {
                if ($this->onError !== null) {
                    ($this->onError)($e);
                }

                if (!$connection->hasResponded()) {
                    $connection->fail(500);
                }
            }

            if (!$connection->hasResponded() && !$connection->isClosed()) {
                $connection->fail(500);
            }
        }
    }

    /** Раз в секунду: закрывает простаивающие keep-alive соединения и «зависшие» недочитанные запросы. */
    private function sweep(): void
    {
        $now = microtime(true);

        foreach ($this->connections as $connection) {
            if ($connection->isStreaming() || $connection->isBusy()) {
                continue;
            }

            $idle = $now - $connection->lastActivity;

            if ($connection->parser->buffered() > 0) {
                # Не только «давно молчит», но и «слишком долго шлёт один запрос» (slowloris: байт раз в 9 секунд).
                $slow = $now - $connection->pendingSince > (float) $this->options['request_deadline'];

                if ($idle > (float) $this->options['header_timeout'] || $slow) {
                    # 408 уже поставлен в очередь, а клиент его не читает: закрываем, а не копим ответы.
                    $connection->hasResponded() ? $connection->close() : $connection->fail(408);
                }

                continue;
            }

            if ($idle > (float) $this->options['keepalive_timeout']) {
                $connection->close();
            }
        }
    }
}
