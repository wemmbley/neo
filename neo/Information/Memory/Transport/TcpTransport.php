<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Transport;

use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;

/**
 * Удалённое подключение и распределённая инфраструктура: демон на другой машине или контейнере,
 * а также единственный вариант в Windows. Вне loopback токен обязателен (проверяет демон при старте).
 * Соединение не постоянное: после connect клиент один раз проходит AUTH, а состояние
 * аутентификации принадлежит соединению.
 */
final class TcpTransport implements TransportContract
{
    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 9510,
        private readonly string $token = '',
    ) {}

    public function name(): string
    {
        return 'tcp';
    }

    public function describe(): string
    {
        return 'tcp://' . $this->address();
    }

    public function token(): string
    {
        return $this->token;
    }

    public function host(): string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function isLoopback(): bool
    {
        return in_array($this->host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }

    public function connect(float $timeout)
    {
        $stream = @stream_socket_client('tcp://' . $this->address(), $code, $message, $timeout);

        if ($stream === false) {
            throw new MemoryConnectionException("Memory: демон недоступен ({$this->describe()}): {$message} [{$code}].");
        }

        self::noDelay($stream);

        return $stream;
    }

    public function listen()
    {
        $server = @stream_socket_server('tcp://' . $this->address(), $code, $message);

        if ($server === false) {
            throw new MemoryException("Не удалось открыть {$this->describe()}: {$message} [{$code}].");
        }

        return $server;
    }

    public function cleanup(): void {}

    /** Отключить алгоритм Нейгла: запросы короткие, задержка важнее. @param resource $stream */
    public static function noDelay($stream): void
    {
        if (function_exists('socket_import_stream') && defined('TCP_NODELAY')) {
            $socket = @socket_import_stream($stream);

            if ($socket !== false && $socket !== null) {
                @socket_set_option($socket, SOL_TCP, TCP_NODELAY, 1);
            }
        }
    }

    private function address(): string
    {
        return str_contains($this->host, ':') && !str_starts_with($this->host, '[')
            ? '[' . $this->host . ']:' . $this->port
            : $this->host . ':' . $this->port;
    }
}
