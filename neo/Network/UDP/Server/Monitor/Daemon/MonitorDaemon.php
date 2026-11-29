<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Daemon;

use Closure;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Http\Server\Socket\Connection;
use Neo\Network\Http\Server\Socket\ParsedRequest;
use Neo\Network\Http\Server\Socket\SocketServer;
use Neo\Network\UDP\Server\Monitor\System\SystemProbe;
use Neo\Network\UDP\Server\Monitor\Wire\Wire;
use RuntimeException;
use Throwable;

/**
 * Демон мониторинга: принимает UDP-пакеты от приложения, считает метрики и отдаёт их дашборду по HTTP/SSE.
 *
 * Всё работает в одном процессе на одном цикле {@see StreamLoop}: UDP-приём, HTTP-сервер дашборда, SSE-клиенты
 * и таймеры. Процесс не связан с приложением, поэтому не отнимает у него ни воркеров, ни памяти.
 *
 *   приложение ──UDP──► демон ──SSE──► браузер
 *                         └──► sqlite (история, пишет только демон)
 */
final class MonitorDaemon
{
    private const int MAX_PACKETS_PER_TICK = 2048;

    private const int SSE_MAX_PENDING = 2_000_000;

    private readonly Aggregator $aggregator;

    /** @var resource|null */
    private $udp = null;

    private ?SocketServer $http = null;

    /** @var array<int, Connection> */
    private array $clients = [];

    /** @var array<string, mixed> */
    private array $system = [];

    private float $startedAt;

    private int $ticks = 0;

    private string $dashboard = '';

    /** @var list<int> */
    private array $timers = [];

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param array{udp_host: string, udp_port: int, http_host: string, http_port: int, token: string, flush_seconds: int, history_seconds?: int} $config
     * @param Closure(string): void|null $log
     */
    public function __construct(
        private readonly StreamLoop $loop,
        private readonly array $config,
        private readonly SystemProbe $probe,
        private readonly ?MetricStore $store = null,
        ?Closure $log = null,
    ) {
        $this->startedAt = microtime(true);
        $this->aggregator = new Aggregator($this->startedAt);
        $this->log = $log ?? static function (string $line): void {};
        $this->system = $probe->sample([]);
    }

    public function aggregator(): Aggregator
    {
        return $this->aggregator;
    }

    public function httpPort(): int
    {
        return $this->http?->port() ?? (int) $this->config['http_port'];
    }

    public function udpPort(): int
    {
        if ($this->udp !== null) {
            $name = (string) stream_socket_get_name($this->udp, false);
            $pos = strrpos($name, ':');

            if ($pos !== false) {
                return (int) substr($name, $pos + 1);
            }
        }

        return (int) $this->config['udp_port'];
    }

    /** Занимает UDP- и HTTP-порт и подписывается на цикл. Цикл запускает вызывающий. */
    public function start(): void
    {
        $this->bindUdp();

        $this->http = new SocketServer(
            $this->loop,
            fn (ParsedRequest $request, Connection $connection) => $this->route($request, $connection),
            ['host' => $this->config['http_host'], 'port' => $this->config['http_port'], 'name' => 'Neo-Monitor', 'max_body' => 65536],
        );
        $this->http->onError(fn (Throwable $e) => ($this->log)('[http] ' . $e::class . ': ' . $e->getMessage()));
        $this->http->listen();

        $html = @file_get_contents(__DIR__ . '/../Views/dashboard.html');
        $this->dashboard = $html === false ? '<!doctype html><title>Neo Monitor</title><p>dashboard.html не найден' : $html;

        $this->timers[] = $this->loop->every(1.0, fn () => $this->tick());
    }

    public function stop(): void
    {
        foreach ($this->timers as $id) {
            $this->loop->cancel($id);
        }

        $this->timers = [];
        $this->flushStore(true);

        foreach ($this->clients as $client) {
            $client->end();
            $client->close();
        }

        $this->clients = [];
        $this->http?->stop();

        if ($this->udp !== null) {
            $this->loop->forget($this->udp);
            @fclose($this->udp);
            $this->udp = null;
        }

        $this->probe->close();
        $this->loop->stop();
    }

    /** Одна секунда работы: системная проба, закрытие корзины, рассылка клиентам, запись истории. */
    public function tick(): void
    {
        $now = microtime(true);
        $pids = $this->aggregator->workerPids($now);
        $pids[] = getmypid();

        try {
            $this->system = $this->probe->sample($pids);
        } catch (Throwable $e) {
            ($this->log)('[system] ' . $e->getMessage());
        }

        $mem = $this->system['mem'] ?? null;

        $this->aggregator->closeSecond((int) $now, [
            'cpu' => $this->system['cpu'] ?? null,
            'mem' => $mem !== null && $mem['total'] > 0 ? round($mem['used'] / $mem['total'] * 100, 1) : null,
        ]);

        $this->ticks++;

        if ($this->clients !== []) {
            $this->broadcast('tick', $this->snapshot($now));
        }

        if ($this->ticks % max(1, (int) $this->config['flush_seconds']) === 0) {
            $this->flushStore(false);
        }

        if ($this->ticks % 600 === 0) {
            $this->store?->prune((int) $now);
        }
    }

    /** @return array<string, mixed> */
    public function snapshot(?float $now = null): array
    {
        $now ??= microtime(true);
        $last = array_slice($this->aggregator->series(10), -10);
        $avg = static fn (string $key): float => $last === [] ? 0.0 : round(array_sum(array_column($last, $key)) / count($last), 1);

        $workers = $this->aggregator->workers($now);
        $procs = $this->system['procs'] ?? [];
        $workerPids = array_column($workers, 'pid');

        foreach ($workers as &$worker) {
            $info = $procs[$worker['pid']] ?? null;
            $worker['cpu'] = $info['cpu'] ?? null;
            $worker['rss'] = $info['rss'] ?? $worker['mem'];
            $worker['threads'] = $info['threads'] ?? null;
            $worker['busy_us'] = null;
        }

        unset($worker);

        $processes = [];
        $selfPid = getmypid();

        foreach ($procs as $pid => $info) {
            $role = in_array($pid, $workerPids, true) ? 'worker' : ($pid === $selfPid ? 'monitor' : 'master');
            $processes[] = ['pid' => $pid, 'role' => $role] + $info;
        }

        usort($processes, static fn (array $a, array $b): int => $a['pid'] <=> $b['pid']);

        $kinds = array_unique(array_column($workers, 'kind'));
        $mode = match (true) {
            $kinds === [] => 'idle',
            count($kinds) > 1 => 'mixed',
            default => $kinds[0],
        };

        return [
            't' => $now,
            'uptime' => round($now - $this->startedAt, 1),
            'mode' => $mode,
            'rps' => $this->aggregator->lastPoint()['rps'] ?? 0,
            'rps10' => $avg('rps'),
            'qps10' => $avg('qps'),
            'point' => $this->aggregator->lastPoint(),
            'routes' => $this->aggregator->routeTable(),
            'workers' => $workers,
            'processes' => $processes,
            'system' => [
                'probe' => $this->probe->name(),
                'cpu' => $this->system['cpu'] ?? null,
                'cores' => $this->system['cores'] ?? [],
                'mem' => $this->system['mem'] ?? null,
                'load' => $this->system['load'] ?? null,
                'top' => $this->system['top'] ?? [],
            ],
            'slow' => array_slice($this->aggregator->slow(), 0, 20),
            'sql' => $this->aggregator->topSql(15),
            'counters' => $this->aggregator->counters(),
            'store' => $this->store === null ? null : ['path' => $this->store->path(), 'ok' => $this->store->available(), 'error' => $this->store->lastError()],
        ];
    }

    // ------------------------------------------------------------------
    // UDP
    // ------------------------------------------------------------------

    private function bindUdp(): void
    {
        $host = (string) $this->config['udp_host'];
        $address = (str_contains($host, ':') && $host[0] !== '[' ? '[' . $host . ']' : $host) . ':' . $this->config['udp_port'];
        $socket = @stream_socket_server('udp://' . $address, $errno, $error, STREAM_SERVER_BIND);

        if ($socket === false) {
            throw new RuntimeException("Не удалось занять UDP {$address}: {$error} ({$errno}). Демон уже запущен?");
        }

        stream_set_blocking($socket, false);

        # Большой буфер приёма: всплеск пакетов, пока демон считает метрики, не должен теряться.
        if (function_exists('socket_import_stream')) {
            try {
                $raw = socket_import_stream($socket);

                if ($raw !== false && $raw !== null) {
                    @socket_set_option($raw, SOL_SOCKET, SO_RCVBUF, 8 * 1024 * 1024);
                }
            } catch (Throwable) {
                # Не критично: останется буфер по умолчанию.
            }
        }

        $this->udp = $socket;
        $this->loop->onReadable($socket, fn () => $this->receive());
    }

    private function receive(): void
    {
        $now = microtime(true);

        for ($i = 0; $i < self::MAX_PACKETS_PER_TICK; $i++) {
            $packet = @stream_socket_recvfrom($this->udp, 65535, 0, $peer);

            if ($packet === false || $packet === '') {
                return;
            }

            $this->aggregator->ingest(Wire::decode($packet), $now);
        }
    }

    // ------------------------------------------------------------------
    // HTTP: дашборд, SSE, API
    // ------------------------------------------------------------------

    private function route(ParsedRequest $request, Connection $connection): void
    {
        $path = $request->path;

        if ($path === '/healthz') {
            $connection->respond(200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store'], "ok\n");

            return;
        }

        if (!$this->hostAllowed($request)) {
            $connection->respond(403, ['Content-Type' => 'text/plain'], "Недопустимый Host\n");

            return;
        }

        $token = (string) $this->config['token'];

        if ($token !== '') {
            $query = [];
            parse_str($request->query, $query);

            # Первый заход по ссылке с ?token=: запоминаем в cookie и убираем токен из адреса.
            if ($path === '/' && isset($query['token']) && hash_equals($token, (string) $query['token'])) {
                $connection->respond(303, [
                    'Location' => '/',
                    'Set-Cookie' => 'neo_monitor=' . rawurlencode($token) . '; Path=/; HttpOnly; SameSite=Strict',
                    'Cache-Control' => 'no-store',
                ]);

                return;
            }

            if (!$this->authorized($request, $query, $token)) {
                $connection->respond(401, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'], "Нужен токен: откройте /?token=...\n");

                return;
            }
        }

        $query = [];
        parse_str($request->query, $query);
        $minutes = max(1, min(1440, (int) ($query['minutes'] ?? 60)));

        match (true) {
            $path === '/' && $request->method === 'GET' => $connection->respond(200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store'], $this->dashboard),
            $path === '/events' && $request->method === 'GET' => $this->subscribe($connection),
            $path === '/api/snapshot' => $this->json($connection, $this->snapshot()),
            $path === '/api/history' => $this->json($connection, ['series' => $this->history($minutes)]),
            $path === '/api/routes' => $this->json($connection, ['routes' => $this->store?->routes(time() - $minutes * 60) ?? []]),
            $path === '/api/slow' => $this->json($connection, ['slow' => $this->store?->slow(time() - $minutes * 60) ?? []]),
            $path === '/api/sql' => $this->json($connection, ['sql' => $this->store?->topSql(time() - $minutes * 60) ?? []]),
            $path === '/api/reset' && $request->method === 'POST' => $this->reset($connection),
            default => $connection->respond(404, ['Content-Type' => 'text/plain; charset=utf-8'], "Не найдено\n"),
        };
    }

    private function subscribe(Connection $connection): void
    {
        $connection->startStream(200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);

        $id = $connection->id();
        $this->clients[$id] = $connection;
        $connection->onClose(function () use ($id): void {
            unset($this->clients[$id]);
        });

        $connection->write("retry: 2000\n\n");
        $connection->write($this->frame('init', [
            'series' => $this->aggregator->series(300),
            'snapshot' => $this->snapshot(),
            'bounds' => Wire::BOUNDS_US,
        ]));
    }

    /** @param array<string, mixed> $data */
    private function broadcast(string $event, array $data): void
    {
        $frame = $this->frame($event, $data);

        foreach ($this->clients as $id => $client) {
            if ($client->isClosed() || $client->pendingBytes() > self::SSE_MAX_PENDING) {
                # Клиент не читает поток: отключаем, чтобы очередь не росла бесконечно.
                $client->close();
                unset($this->clients[$id]);

                continue;
            }

            $client->write($frame);
        }
    }

    /** @param array<string, mixed> $data */
    private function frame(string $event, array $data): string
    {
        return 'event: ' . $event . "\ndata: " . self::encode($data) . "\n\n";
    }

    /** @param array<string, mixed> $data */
    private function json(Connection $connection, array $data): void
    {
        $connection->respond(200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'], self::encode($data));
    }

    private function reset(Connection $connection): void
    {
        $this->aggregator->reset();
        $this->json($connection, ['ok' => true]);
    }

    /** @return list<array<string, mixed>> */
    private function history(int $minutes): array
    {
        if ($this->store !== null && $this->store->available()) {
            $rows = $this->store->series(time() - $minutes * 60);

            if ($rows !== []) {
                return $rows;
            }
        }

        return $this->aggregator->series($minutes * 60);
    }

    /** @param array<string, mixed> $query */
    private function authorized(ParsedRequest $request, array $query, string $token): bool
    {
        $auth = $request->header('Authorization', '');

        if (str_starts_with((string) $auth, 'Bearer ') && hash_equals($token, trim(substr((string) $auth, 7)))) {
            return true;
        }

        if (isset($query['token']) && hash_equals($token, (string) $query['token'])) {
            return true;
        }

        foreach (explode(';', (string) $request->header('Cookie', '')) as $pair) {
            $eq = strpos($pair, '=');

            if ($eq !== false && trim(substr($pair, 0, $eq)) === 'neo_monitor' && hash_equals($token, rawurldecode(trim(substr($pair, $eq + 1))))) {
                return true;
            }
        }

        return false;
    }

    /** Защита от DNS rebinding: на loopback принимаем только запросы с «своим» Host. */
    private function hostAllowed(ParsedRequest $request): bool
    {
        $bound = (string) $this->config['http_host'];

        if (!in_array($bound, ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
            return true;
        }

        $host = strtolower((string) $request->header('Host', ''));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        return in_array(trim($host, '[]'), ['127.0.0.1', 'localhost', '::1', ''], true);
    }

    /** @param array<string, mixed> $data */
    private static function encode(array $data): string
    {
        return (string) json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ------------------------------------------------------------------

    private function flushStore(bool $final): void
    {
        if ($this->store === null) {
            return;
        }

        $span = $final ? max(1, $this->ticks % max(1, (int) $this->config['flush_seconds'])) : max(1, (int) $this->config['flush_seconds']);
        $points = $this->aggregator->series($span);
        $pending = $this->aggregator->drainPending();

        if ($points === [] && $pending['routes'] === []) {
            return;
        }

        $mem = $this->system['mem'] ?? null;
        $count = max(1, count($points));
        $col = static fn (string $key): array => array_filter(array_column($points, $key), static fn ($v): bool => $v !== null);
        $cpu = $col('cpu');

        $this->store->write((int) microtime(true), $pending, [
            'rps' => round(array_sum($col('rps')) / $count, 2),
            'qps' => round(array_sum($col('qps')) / $count, 2),
            'p50' => $points === [] ? 0 : max($col('p50') ?: [0]),
            'p95' => $points === [] ? 0 : max($col('p95') ?: [0]),
            'p99' => $points === [] ? 0 : max($col('p99') ?: [0]),
            'err' => array_sum($col('err')),
            'cpu' => $cpu === [] ? null : round(array_sum($cpu) / count($cpu), 1),
            'mem_used' => $mem['used'] ?? null,
            'mem_total' => $mem['total'] ?? null,
        ]);
    }
}
