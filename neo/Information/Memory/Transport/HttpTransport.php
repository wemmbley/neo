<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Transport;

use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;

/**
 * Опциональный административный API демона: мониторинг и диагностика по HTTP (JSON), метрики для Prometheus.
 * Для рабочих запросов `Memory::` не используется (это медленнее сокетов): только слушающая сторона.
 *
 *   GET  /health            без токена
 *   GET  /stats             счётчики, объём, снимки
 *   GET  /metrics           Prometheus
 *   GET  /keys?prefix=&limit=
 *   GET  /entry?key=        метаданные и превью значения
 *   DELETE /entry?key=
 *   GET  /log?limit=        журнал демона из sqlite
 *   POST /flush  /prune  /save  /cleanup
 *
 * Токен: заголовок `Authorization: Bearer <токен>` или параметр `?token=`.
 */
final class HttpTransport implements TransportContract
{
    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 9511,
        private readonly string $token = '',
    ) {}

    public function name(): string
    {
        return 'http';
    }

    public function describe(): string
    {
        return 'http://' . (str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host) . ':' . $this->port;
    }

    public function token(): string
    {
        return $this->token;
    }

    public function isLoopback(): bool
    {
        return in_array($this->host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }

    public function connect(float $timeout)
    {
        throw new MemoryConnectionException('HttpTransport — административный API демона, клиентом Memory:: он быть не может. Используйте unix или tcp.');
    }

    public function listen()
    {
        $address = str_contains($this->host, ':') && !str_starts_with($this->host, '[')
            ? '[' . $this->host . ']:' . $this->port
            : $this->host . ':' . $this->port;

        $server = @stream_socket_server('tcp://' . $address, $code, $message);

        if ($server === false) {
            throw new MemoryException("Не удалось открыть {$this->describe()}: {$message} [{$code}].");
        }

        return $server;
    }

    public function cleanup(): void {}
}
