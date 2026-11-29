<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Daemon;

use Neo\Network\UDP\Server\Monitor\Wire\Wire;

/**
 * Состояние мониторинга в памяти демона: секундные корзины, таблица маршрутов, воркеры, SQL, медленные запросы.
 *
 * Принимает декодированные пакеты ({@see Wire::decode()}) и раз в секунду закрывает корзину
 * ({@see closeSecond()}). Всё ограничено по размеру: число маршрутов, SQL, история.
 * Тяжёлые вычисления (квантили, вердикты) делаются здесь, а не в приложении.
 */
final class Aggregator
{
    public const int RING_SECONDS = 900;

    public const int WINDOW_SECONDS = 10;

    private const int MAX_ROUTES = 500;

    private const int MAX_SQL = 2000;

    private const int MAX_SLOW = 100;

    private const int WORKER_TTL = 30;

    /** @var array<string, array<string, mixed>> текущая секунда */
    private array $current = [];

    /** @var list<array{t: int, routes: array<string, array<string, mixed>>}> последние WINDOW_SECONDS закрытых секунд */
    private array $recent = [];

    /** @var list<array<string, mixed>> */
    private array $ring = [];

    /** @var array<int, array<string, mixed>> */
    private array $workers = [];

    /** @var array<int, array{text: string|null, count: int, us: int, max: int, last: int}> */
    private array $sql = [];

    /** @var list<array<string, mixed>> */
    private array $slow = [];

    /** @var array<string, array<string, mixed>> накопитель для записи в БД (раз в N секунд) */
    private array $pendingRoutes = [];

    /** @var array<int, array{0: int, 1: int, 2: int}> */
    private array $pendingSql = [];

    /** @var array<int, string> */
    private array $pendingText = [];

    /** @var list<array<string, mixed>> */
    private array $pendingSlow = [];

    private int $packets = 0;

    private int $dropped = 0;

    private int $requests = 0;

    public function __construct(private readonly float $startedAt = 0.0) {}

    // ------------------------------------------------------------------
    // Приём
    // ------------------------------------------------------------------

    /** @param array<string, mixed>|null $message результат Wire::decode() */
    public function ingest(?array $message, float $now): void
    {
        if ($message === null) {
            $this->dropped++;

            return;
        }

        $this->packets++;
        $pid = (int) $message['pid'];

        switch ($message['type']) {
            case Wire::TYPE_REQ:
                $this->touchWorker($pid, 'sync', $now);
                $this->workers[$pid]['reqs']++;
                $this->workers[$pid]['busy_us'] += $message['busy_us'];
                $this->addRoute($this->current, $message['route'], $this->fromRequest($message));
                $this->addQueries($message['queries'], $message['route'], $now);

                if (($message['flags'] & Wire::FLAG_SLOW) !== 0) {
                    $this->addSlow($message, $now);
                }

                $this->requests++;

                break;

            case Wire::TYPE_SLOW:
                $this->touchWorker($pid, 'swoole', $now);
                $this->addSlow($message, $now);

                break;

            case Wire::TYPE_BATCH:
                $this->touchWorker($pid, $message['kind'] === 1 ? 'sync' : 'swoole', $now);
                $worker = &$this->workers[$pid];
                $worker['lag_us'] = $message['lag_us'];
                $worker['coroutines'] = $message['coroutines'] ?: $worker['coroutines'];
                $worker['mem'] = $message['mem'] ?: $worker['mem'];

                if ($message['pool']['max'] > 0) {
                    $worker['pool'] = $message['pool'];
                }

                unset($worker);

                foreach ($message['routes'] as $name => $route) {
                    $this->workers[$pid]['reqs'] += $route['count'];
                    $this->workers[$pid]['busy_us'] += $route['busy'];
                    $this->requests += $route['count'];
                    $this->addRoute($this->current, $name, $route);
                }

                $this->addQueries($message['queries'], null, $now);

                break;
        }
    }

    /**
     * Закрывает текущую секунду: возвращает точку для графиков и кладёт её в историю.
     *
     * @param array<string, mixed> $extra дополнительные поля точки (например, нагрузка CPU из системной пробы)
     * @return array<string, mixed>
     */
    public function closeSecond(int $second, array $extra = []): array
    {
        $routes = $this->current;
        $this->current = [];

        $total = $this->blank();

        foreach ($routes as $name => $route) {
            $this->merge($total, $route);
            $this->mergePending($name, $route);
        }

        $this->recent[] = ['t' => $second, 'routes' => $routes];

        if (count($this->recent) > self::WINDOW_SECONDS) {
            array_shift($this->recent);
        }

        $point = [
            't' => $second,
            'rps' => $total['count'],
            'qps' => $total['db_n'],
            'err' => $total['s5'],
            'avg' => $total['count'] > 0 ? round($total['lat'] / $total['count'] / 1000, 2) : 0.0,
            'p50' => round(Wire::quantile($total['hist'], 0.50, $total['lat_max']), 2),
            'p95' => round(Wire::quantile($total['hist'], 0.95, $total['lat_max']), 2),
            'p99' => round(Wire::quantile($total['hist'], 0.99, $total['lat_max']), 2),
            'busy' => round($total['busy'] / 1_000_000, 3),
        ] + $extra;

        $this->ring[] = $point;

        if (count($this->ring) > self::RING_SECONDS) {
            array_shift($this->ring);
        }

        return $point;
    }

    // ------------------------------------------------------------------
    // Выдача
    // ------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function series(int $seconds): array
    {
        return array_slice($this->ring, -max(1, $seconds));
    }

    /** @return array<string, mixed>|null */
    public function lastPoint(): ?array
    {
        return $this->ring === [] ? null : $this->ring[array_key_last($this->ring)];
    }

    /**
     * Таблица маршрутов за последние секунды (окно скользящее) с долями времени и подсказками.
     *
     * @return list<array<string, mixed>>
     */
    public function routeTable(): array
    {
        $merged = [];
        $seconds = max(1, count($this->recent));

        foreach ($this->recent as $bucket) {
            foreach ($bucket['routes'] as $name => $route) {
                $merged[$name] ??= $this->blank();
                $this->merge($merged[$name], $route);
            }
        }

        $rows = [];

        foreach ($merged as $name => $r) {
            $count = $r['count'];

            if ($count === 0) {
                continue;
            }

            $lat = max(1, $r['lat']);
            $db = $r['db'] / $lat;
            $pool = $r['pool'] / $lat;
            $view = $r['view'] / $lat;
            $http = $r['http'] / $lat;
            $cpu = $r['cpu'] / $lat;
            $other = max(0.0, 1 - $db - $pool - $view - $http);

            $row = [
                'route' => $name,
                'rps' => round($count / $seconds, 1),
                'count' => $count,
                'avg' => round($lat / $count / 1000, 2),
                'p50' => round(Wire::quantile($r['hist'], 0.50, $r['lat_max']), 2),
                'p95' => round(Wire::quantile($r['hist'], 0.95, $r['lat_max']), 2),
                'p99' => round(Wire::quantile($r['hist'], 0.99, $r['lat_max']), 2),
                'max' => round($r['lat_max'] / 1000, 2),
                'err' => round($r['s5'] / $count * 100, 1),
                's4' => round($r['s4'] / $count * 100, 1),
                'qpr' => round($r['db_n'] / $count, 1),
                'db' => round($db * 100),
                'pool' => round($pool * 100),
                'view' => round($view * 100),
                'http' => round($http * 100),
                'cpu' => $r['cpu'] > 0 ? round($cpu * 100) : null,
                'other' => round($other * 100),
            ];

            $row['hints'] = $this->hints($row, $r);
            $rows[] = $row;
        }

        usort($rows, static fn (array $a, array $b): int => $b['rps'] <=> $a['rps']);

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function workers(float $now): array
    {
        $out = [];

        foreach ($this->workers as $pid => $w) {
            if ($now - $w['seen'] > self::WORKER_TTL) {
                unset($this->workers[$pid]);

                continue;
            }

            $out[] = ['pid' => $pid] + $w;
        }

        usort($out, static fn (array $a, array $b): int => $a['pid'] <=> $b['pid']);

        return $out;
    }

    /** @return list<int> */
    public function workerPids(float $now): array
    {
        $pids = [];

        foreach ($this->workers as $pid => $w) {
            if ($now - $w['seen'] <= self::WORKER_TTL) {
                $pids[] = $pid;
            }
        }

        return $pids;
    }

    /** @return list<array<string, mixed>> SQL по суммарному времени с момента запуска/сброса */
    public function topSql(int $limit = 15): array
    {
        $rows = [];

        foreach ($this->sql as $hash => $q) {
            $rows[] = [
                'hash' => $hash,
                'sql' => $q['text'] ?? ('#' . dechex($hash)),
                'count' => $q['count'],
                'total_ms' => round($q['us'] / 1000, 1),
                'avg_ms' => round($q['us'] / max(1, $q['count']) / 1000, 2),
                'max_ms' => round($q['max'] / 1000, 2),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['total_ms'] <=> $a['total_ms']);

        return array_slice($rows, 0, $limit);
    }

    /** @return list<array<string, mixed>> новые сверху */
    public function slow(): array
    {
        return array_reverse($this->slow);
    }

    /** @return array<string, mixed> */
    public function counters(): array
    {
        return ['packets' => $this->packets, 'dropped' => $this->dropped, 'requests' => $this->requests];
    }

    /** Данные для записи в БД за прошедший интервал; накопитель очищается. @return array{routes: array<string, array<string, mixed>>, sql: array<int, array{0: int, 1: int, 2: int}>, text: array<int, string>, slow: list<array<string, mixed>>} */
    public function drainPending(): array
    {
        $out = ['routes' => $this->pendingRoutes, 'sql' => $this->pendingSql, 'text' => $this->pendingText, 'slow' => $this->pendingSlow];
        $this->pendingRoutes = [];
        $this->pendingSql = [];
        $this->pendingText = [];
        $this->pendingSlow = [];

        return $out;
    }

    public function reset(): void
    {
        $this->current = [];
        $this->recent = [];
        $this->ring = [];
        $this->sql = [];
        $this->slow = [];
        $this->requests = 0;
    }

    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return [
            'count' => 0, 's2' => 0, 's3' => 0, 's4' => 0, 's5' => 0,
            'lat' => 0, 'lat_max' => 0, 'busy' => 0,
            'db_n' => 0, 'db' => 0, 'pool' => 0, 'view' => 0, 'http' => 0, 'cpu' => 0,
            'hist' => array_fill(0, Wire::BUCKETS, 0),
        ];
    }

    /** @param array<string, mixed> $into @param array<string, mixed> $r */
    private function merge(array &$into, array $r): void
    {
        foreach (['count', 's2', 's3', 's4', 's5', 'lat', 'busy', 'db_n', 'db', 'pool', 'view', 'http', 'cpu'] as $key) {
            $into[$key] += $r[$key];
        }

        $into['lat_max'] = max($into['lat_max'], $r['lat_max']);

        foreach ($r['hist'] as $i => $n) {
            $into['hist'][$i] += $n;
        }
    }

    /** @param array<string, array<string, mixed>> $target @param array<string, mixed> $r */
    private function addRoute(array &$target, string $name, array $r): void
    {
        if (!isset($target[$name]) && count($target) >= self::MAX_ROUTES) {
            $name = '(other)';
        }

        $target[$name] ??= $this->blank();
        $this->merge($target[$name], $r);
    }

    private function mergePending(string $name, array $route): void
    {
        if (!isset($this->pendingRoutes[$name]) && count($this->pendingRoutes) >= self::MAX_ROUTES) {
            $name = '(other)';
        }

        $this->pendingRoutes[$name] ??= $this->blank();
        $this->merge($this->pendingRoutes[$name], $route);
    }

    /** @param array<string, mixed> $m @return array<string, mixed> */
    private function fromRequest(array $m): array
    {
        $r = $this->blank();
        $r['count'] = 1;
        $class = intdiv((int) $m['status'], 100);
        $r[match ($class) { 2 => 's2', 3 => 's3', 4 => 's4', default => 's5' }] = 1;
        $r['lat'] = $r['lat_max'] = $m['latency_us'];
        $r['busy'] = $m['busy_us'];
        $r['db_n'] = $m['queries_total'];
        $r['db'] = $m['db_us'];
        $r['pool'] = $m['pool_us'];
        $r['view'] = $m['view_us'];
        $r['http'] = $m['http_us'];
        $r['cpu'] = $m['cpu_us'];
        $r['hist'][Wire::bucket($m['latency_us'])] = 1;

        return $r;
    }

    /** @param array<int, array{0: int, 1: int, 2: int, 3: string|null}> $queries */
    private function addQueries(array $queries, ?string $route, float $now): void
    {
        foreach ($queries as $hash => [$count, $us, $max, $text]) {
            if (!isset($this->sql[$hash])) {
                if (count($this->sql) >= self::MAX_SQL) {
                    $this->evictSql();
                }

                $this->sql[$hash] = ['text' => null, 'count' => 0, 'us' => 0, 'max' => 0, 'last' => 0];
            }

            $q = &$this->sql[$hash];
            $q['count'] += $count;
            $q['us'] += $us;
            $q['max'] = max($q['max'], $max);
            $q['last'] = (int) $now;

            if ($text !== null && $text !== '') {
                $q['text'] = $text;
                $this->pendingText[$hash] = $text;
            }

            unset($q);

            $p = $this->pendingSql[$hash] ?? [0, 0, 0];
            $this->pendingSql[$hash] = [$p[0] + $count, $p[1] + $us, max($p[2], $max)];
        }
    }

    private function evictSql(): void
    {
        uasort($this->sql, static fn (array $a, array $b): int => $a['last'] <=> $b['last']);
        $this->sql = array_slice($this->sql, (int) (self::MAX_SQL / 4), null, true);
    }

    /** @param array<string, mixed> $m */
    private function addSlow(array $m, float $now): void
    {
        $queries = [];

        foreach ($m['queries'] as $hash => [$count, $us, $max, $text]) {
            $queries[] = ['sql' => $text ?? ($this->sql[$hash]['text'] ?? '#' . dechex($hash)), 'count' => $count, 'ms' => round($us / 1000, 2)];
        }

        usort($queries, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);

        $entry = [
            't' => (int) $now,
            'route' => $m['route'],
            'status' => $m['status'],
            'ms' => round($m['latency_us'] / 1000, 1),
            'busy_ms' => round($m['busy_us'] / 1000, 1),
            'db_ms' => round($m['db_us'] / 1000, 1),
            'pool_ms' => round($m['pool_us'] / 1000, 1),
            'cpu_ms' => round($m['cpu_us'] / 1000, 1),
            'queries' => $m['queries_total'],
            'pid' => $m['pid'],
            'sql' => array_slice($queries, 0, 3),
        ];

        $this->slow[] = $entry;

        if (count($this->pendingSlow) < self::MAX_SLOW) {
            $this->pendingSlow[] = $entry;
        }

        if (count($this->slow) > self::MAX_SLOW) {
            array_shift($this->slow);
        }
    }

    private function touchWorker(int $pid, string $kind, float $now): void
    {
        $this->workers[$pid] ??= ['kind' => $kind, 'reqs' => 0, 'busy_us' => 0, 'lag_us' => 0, 'coroutines' => 0, 'mem' => 0, 'pool' => null, 'since' => (int) $now];
        $this->workers[$pid]['seen'] = $now;
        $this->workers[$pid]['kind'] = $kind;
    }

    /**
     * Подсказки о причине: эвристики по долям времени. Это «куда смотреть», а не диагноз.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $r
     * @return list<string>
     */
    private function hints(array $row, array $r): array
    {
        $hints = [];

        if ($row['pool'] >= 25) {
            $hints[] = 'pool';
        }

        if ($row['db'] >= 50) {
            $hints[] = 'db';
        }

        if ($row['qpr'] >= 10) {
            $hints[] = 'n+1';
        }

        if ($row['cpu'] !== null) {
            if ($row['cpu'] >= 70) {
                $hints[] = 'cpu';
            } elseif ($row['other'] >= 70 && $row['cpu'] <= 20 && $row['avg'] >= 20) {
                $hints[] = 'wait'; # время тратится не на CPU и не на БД: sleep, файлы, внешний сервис
            }
        } elseif ($row['other'] >= 70 && $row['avg'] >= 5) {
            $hints[] = 'php';
        }

        if ($row['count'] >= 20 && $row['p50'] > 0 && $row['p99'] > 8 * $row['p50']) {
            $hints[] = 'tail';
        }

        if ($row['err'] >= 5) {
            $hints[] = 'errors';
        }

        return $hints;
    }
}
