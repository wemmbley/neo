<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Performance;

use Neo\Network\Http\Client\Exceptions\ConnectionException;
use Neo\Network\Http\Client\Exceptions\TimeoutException;
use Neo\Network\Http\Client\Facades\Http;
use Throwable;

/**
 * Клиент к HTTP-API демона мониторинга (php cli serve:monitor).
 *
 * Админка ходит к демону с сервера, а не из браузера: администратор может сидеть удалённо, а демон по умолчанию
 * слушает только 127.0.0.1. Токен уходит заголовком Authorization и в браузер не попадает.
 *
 * Не нагружает ни демон, ни сайт: ответ кэшируется в памяти процесса на ttl секунд (по умолчанию 1), поэтому
 * сколько бы администраторов ни держали страницу открытой, демон получает не больше одного запроса в секунду
 * на воркер. Запрос идёт через curl с хуками Swoole (корутина), воркер не блокируется. Таймаут короткий.
 */
final class MonitorClient
{
    /** @var array<string, array{0: float, 1: array<string, mixed>}> */
    private static array $cache = [];

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $token = '',
        private readonly float $timeout = 3.0,
        private readonly float $ttl = 1.0,
    ) {}

    public static function fromConfig(): self
    {
        $host = (string) config('monitor.http_host', '127.0.0.1');
        $host = in_array($host, ['', '0.0.0.0', '::'], true) ? '127.0.0.1' : $host;

        return new self(
            $host,
            (int) config('monitor.http_port', 9501),
            (string) config('monitor.token', ''),
            (float) config('admin.plugins.performance.timeout', 3.0),
            (float) config('admin.plugins.performance.cache_ttl', 1),
        );
    }

    public function timeout(): float
    {
        return $this->timeout;
    }

    public function address(): string
    {
        return $this->host . ':' . $this->port;
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        return $this->get('/api/snapshot');
    }

    /** @return list<array<string, mixed>> */
    public function history(int $minutes = 5): array
    {
        $minutes = max(1, min(60, $minutes));

        return (array) ($this->get('/api/history', ['minutes' => $minutes])['series'] ?? []);
    }

    /**
     * @param array<string, scalar> $query
     * @return array<string, mixed>
     * @throws MonitorUnavailable
     */
    public function get(string $path, array $query = []): array
    {
        $key = $path . '?' . http_build_query($query);
        $now = microtime(true);

        if (isset(self::$cache[$key]) && $now - self::$cache[$key][0] < $this->ttl) {
            return self::$cache[$key][1];
        }

        try {
            # Connection: close: демон однопоточный, держать соединение незачем.
            $request = Http::baseUrl('http://' . $this->address())->acceptJson()->withHeader('Connection', 'close')->timeout($this->timeout);
            $this->token !== '' && $request = $request->withToken($this->token);
            $response = $request->get($path, $query);
        } catch (TimeoutException $e) {
            # TimeoutException наследует ConnectionException: ловим раньше, иначе «не успел ответить» выглядит как «не запущен».
            throw new MonitorUnavailable('timeout', $e->getMessage());
        } catch (ConnectionException $e) {
            throw new MonitorUnavailable('connect', $e->getMessage());
        } catch (Throwable $e) {
            throw new MonitorUnavailable('error', $e->getMessage());
        }

        if ($response->status() === 401) {
            throw new MonitorUnavailable('auth', 'HTTP 401');
        }

        if (!$response->successful()) {
            throw new MonitorUnavailable('error', 'HTTP ' . $response->status());
        }

        $data = $response->json();

        if (!is_array($data)) {
            throw new MonitorUnavailable('error', 'Ответ демона не JSON');
        }

        # Кэш не растёт: хранится не больше десятка ключей (snapshot + history по разным окнам).
        count(self::$cache) > 12 && self::$cache = [];

        return (self::$cache[$key] = [$now, $data])[1];
    }

    public function reset(): void
    {
        try {
            $request = Http::baseUrl('http://' . $this->address())->timeout($this->timeout);
            $this->token !== '' && $request = $request->withToken($this->token);
            $request->post('/api/reset');
        } catch (Throwable $e) {
            throw new MonitorUnavailable('error', $e->getMessage());
        }

        self::$cache = [];
    }
}
