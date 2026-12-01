<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Transport;

use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;

/**
 * Основной локальный транспорт Sync-FPM: Unix-сокет. Доступ ограничен правами на файл (0600),
 * поэтому токен не нужен. Клиентское соединение постоянное: воркер FPM не платит за connect на каждый запрос.
 */
final class UnixSocketTransport implements TransportContract
{
    public function __construct(private readonly string $path) {}

    public function name(): string
    {
        return 'unix';
    }

    public function describe(): string
    {
        return 'unix://' . $this->path;
    }

    public function token(): string
    {
        return '';
    }

    public function path(): string
    {
        return $this->path;
    }

    public function connect(float $timeout)
    {
        $stream = @stream_socket_client(
            'unix://' . $this->path,
            $code,
            $message,
            $timeout,
            STREAM_CLIENT_CONNECT | STREAM_CLIENT_PERSISTENT,
        );

        if ($stream === false) {
            throw new MemoryConnectionException("Memory: демон недоступен ({$this->describe()}): {$message} [{$code}]. Запустите `php cli serve:memory`.");
        }

        return $stream;
    }

    public function listen()
    {
        $directory = dirname($this->path);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new MemoryException("Не удалось создать папку сокета {$directory}.");
        }

        if (file_exists($this->path)) {
            # Живой демон на этом сокете — второй запускать нельзя; мёртвый файл — убираем.
            $probe = @stream_socket_client('unix://' . $this->path, $code, $message, 0.2);

            if ($probe !== false) {
                fclose($probe);

                throw new MemoryException("Демон Memory уже слушает {$this->describe()}.");
            }

            @unlink($this->path);
        }

        $server = @stream_socket_server('unix://' . $this->path, $code, $message);

        if ($server === false) {
            throw new MemoryException("Не удалось открыть {$this->describe()}: {$message} [{$code}].");
        }

        @chmod($this->path, 0o600);

        return $server;
    }

    public function cleanup(): void
    {
        if (file_exists($this->path) || is_link($this->path)) {
            @unlink($this->path);
        }
    }
}
