<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Queues;

use Neo\Foundation\Queue\QueueManager;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Query\Builder;
use Throwable;

/**
 * Данные для мониторинга очередей: размеры очередей, история попыток, воркеры, провалившиеся задачи.
 *
 * Источники:
 *   - драйвер очереди (QueueManager): размеры очередей и, для драйвера database, таблица jobs (в работе, отложено, ждут);
 *   - queue_monitor_jobs / queue_monitor_workers: их пишет QueueRecorder в процессе воркера (`serve:queue`);
 *   - failed_jobs: задачи, исчерпавшие попытки (общая для всех драйверов).
 *
 * Все запросы ограничены (LIMIT, окно по времени), на истории стоят индексы. Страницы запрашивают данные по таймеру,
 * поэтому тяжёлый обзор кэшируется в памяти процесса на 3 секунды: сколько бы вкладок ни было открыто, БД получает
 * один расчёт за это время на воркер.
 */
final class QueueInspector
{
    private const WINDOW = 3600;

    private const ALIVE = 30;

    /** @var array<string, array{0: float, 1: array<string, mixed>}> */
    private static array $cache = [];

    /** @param array<string, mixed> $monitor config queue.monitor */
    public function __construct(
        private readonly QueueManager $queues,
        private readonly DatabaseManager $db,
        private readonly array $monitor = [],
    ) {}

    public static function make(): self
    {
        return new self(kernel(QueueManager::class), kernel(DatabaseManager::class), (array) config('queue.monitor', []));
    }

    /** Включён ли сбор истории и применена ли миграция. */
    public function ready(): bool
    {
        if (!filter_var($this->monitor['enabled'] ?? true, FILTER_VALIDATE_BOOL)) {
            return false;
        }

        try {
            $this->jobsTable()->limit(1)->get();
            $this->workersTable()->limit(1)->get();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function overview(): array
    {
        return $this->cached('overview', 3.0, fn (): array => $this->buildOverview());
    }

    /**
     * История попыток, новые сверху. Курсор: before = id последней строки предыдущей страницы.
     *
     * @param array{status?: string, queue?: string, q?: string} $filters
     * @return array{rows: list<array<string, mixed>>, next: int|null}
     */
    public function jobs(array $filters, ?int $before, int $limit): array
    {
        $query = $this->jobsTable()->orderByDesc('id');
        $status = (string) ($filters['status'] ?? '');
        $queue = (string) ($filters['queue'] ?? '');
        $needle = trim((string) ($filters['q'] ?? ''));

        $status !== '' && in_array($status, ['processed', 'failed', 'retrying'], true) && $query->where('status', $status);
        $queue !== '' && $query->where('queue', $queue);
        $needle !== '' && $query->where('name', 'like', '%' . str_replace(['%', '_'], '', $needle) . '%');
        $before !== null && $before > 0 && $query->where('id', '<', $before);

        $rows = $query->limit($limit + 1)->get();
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return ['rows' => $rows, 'next' => $more && $rows !== [] ? (int) $rows[array_key_last($rows)]['id'] : null];
    }

    /**
     * Ожидающие, отложенные и взятые в работу задачи. Только драйвер database: у брокера есть лишь счётчики.
     *
     * @return array{supported: bool, rows: list<array<string, mixed>>}
     */
    public function pending(int $limit): array
    {
        $config = $this->connectionConfig();

        if (($config['driver'] ?? '') !== 'database') {
            return ['supported' => false, 'rows' => []];
        }

        $now = time();
        $rows = $this->db->connection($config['connection'] ?? null)->table((string) ($config['table'] ?? 'jobs'))
            ->select('id', 'queue', 'attempts', 'reserved_at', 'available_at', 'created_at', 'payload')
            ->orderBy('id')->limit($limit)->get();

        return ['supported' => true, 'rows' => array_map(function (array $row) use ($now): array {
            $envelope = json_decode((string) $row['payload'], true);

            return [
                'id' => (int) $row['id'],
                'queue' => (string) $row['queue'],
                'name' => is_array($envelope) ? (string) ($envelope['job'] ?? '?') : '?',
                'attempts' => (int) $row['attempts'],
                'state' => $row['reserved_at'] !== null ? 'reserved' : ((int) $row['available_at'] > $now ? 'delayed' : 'pending'),
                'available_at' => (int) $row['available_at'],
                'created_at' => (int) $row['created_at'],
            ];
        }, $rows)];
    }

    /**
     * Провалившиеся задачи, новые сверху, постранично.
     *
     * @return array{rows: list<array<string, mixed>>, more: bool, total: int}
     */
    public function failed(int $page, int $perPage): array
    {
        $table = $this->failedTable();
        $rows = $table->orderByDesc('id')->forPage(max(1, $page), $perPage + 1)->get();
        $more = count($rows) > $perPage;

        return [
            'rows' => array_map(static function (array $row): array {
                $envelope = json_decode((string) $row['payload'], true);

                return [
                    'id' => (int) $row['id'],
                    'uuid' => (string) $row['uuid'],
                    'connection' => (string) $row['connection'],
                    'queue' => (string) $row['queue'],
                    'name' => is_array($envelope) ? (string) ($envelope['job'] ?? '?') : '?',
                    'exception' => mb_substr((string) $row['exception'], 0, 8000),
                    'failed_at' => (string) $row['failed_at'],
                ];
            }, array_slice($rows, 0, $perPage)),
            'more' => $more,
            'total' => $this->queues->failed()->count(),
        ];
    }

    /** Возвращает провалившуюся задачу в очередь (payload прежний: те же подпись и uuid). */
    public function retry(string $id): bool
    {
        $row = $this->queues->failed()->find($id);

        if ($row === null) {
            return false;
        }

        $this->queues->connection((string) $row['connection'])->push((string) $row['payload'], (string) $row['queue']);

        return $this->queues->failed()->forget((string) $row['id']);
    }

    /** @return int сколько задач возвращено */
    public function retryAll(int $max = 1000): int
    {
        $count = 0;

        foreach ($this->failedTable()->orderBy('id')->limit($max)->get() as $row) {
            try {
                $this->queues->connection((string) $row['connection'])->push((string) $row['payload'], (string) $row['queue']);
                $this->queues->failed()->forget((string) $row['id']);
                $count++;
            } catch (Throwable) {
                # Одна неудавшаяся задача не должна останавливать остальные.
            }
        }

        return $count;
    }

    public function forget(string $id): bool
    {
        return $this->queues->failed()->forget($id);
    }

    public function flush(): int
    {
        return $this->queues->failed()->flush();
    }

    /** @return array{rows: list<array<string, mixed>>, ready: bool} */
    public function workers(): array
    {
        $now = time();

        try {
            $rows = $this->workersTable()->orderBy('started_at')->limit(200)->get();
        } catch (Throwable) {
            return ['rows' => [], 'ready' => false];
        }

        return ['ready' => true, 'rows' => array_map(static function (array $w) use ($now): array {
            $alive = $now - (int) $w['last_seen'] <= self::ALIVE;

            return [
                'id' => (string) $w['id'], 'pid' => (int) $w['pid'], 'host' => (string) $w['host'],
                'connection' => (string) $w['connection'], 'queues' => (string) $w['queues'],
                'status' => $alive ? (string) $w['status'] : 'stale',
                'current' => $alive ? $w['current'] : null,
                'uptime' => max(0, $now - (int) $w['started_at']),
                'last_seen' => (int) $w['last_seen'],
                'processed' => (int) $w['processed'], 'failed' => (int) $w['failed'], 'memory' => (int) $w['memory'],
            ];
        }, $rows)];
    }

    /** @return array<string, mixed> */
    private function buildOverview(): array
    {
        $now = time();
        $connection = $this->queues->getDefaultConnection();
        $config = $this->connectionConfig();
        $driver = (string) ($config['driver'] ?? '');
        $ready = $this->ready();

        $rows = $ready
            ? $this->jobsTable()->select('queue', 'name', 'status', 'duration_ms', 'wait_ms', 'finished_at')
                ->where('finished_at', '>=', $now - self::WINDOW)->limit(20000)->get()
            : [];

        $minutes = array_fill(0, 60, ['processed' => 0, 'failed' => 0, 'retrying' => 0]);
        $durations = [];
        $waits = [];
        $byName = [];
        $byQueue = [];

        foreach ($rows as $row) {
            $minute = min(59, max(0, intdiv($now - (int) $row['finished_at'], 60)));
            $status = (string) $row['status'];
            $minutes[$minute][$status] = ($minutes[$minute][$status] ?? 0) + 1;

            $name = (string) $row['name'];
            $byName[$name] ??= ['name' => $name, 'count' => 0, 'failed' => 0, 'ms' => 0, 'max' => 0];
            $byName[$name]['count']++;
            $status === 'failed' && $byName[$name]['failed']++;

            $queue = (string) $row['queue'];
            $byQueue[$queue] = ($byQueue[$queue] ?? 0) + 1;

            if ($status === 'processed' && $row['duration_ms'] !== null) {
                $ms = (int) $row['duration_ms'];
                $durations[] = $ms;
                $byName[$name]['ms'] += $ms;
                $byName[$name]['max'] = max($byName[$name]['max'], $ms);
            }

            $row['wait_ms'] !== null && $waits[] = (int) $row['wait_ms'];
        }

        sort($durations);
        $processed = count($durations);
        $failedRuns = array_sum(array_column($minutes, 'failed'));
        $runs = $processed + $failedRuns;

        $top = array_values($byName);
        usort($top, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $top = array_map(static fn (array $t): array => [
            'name' => $t['name'], 'count' => $t['count'], 'failed' => $t['failed'], 'max_ms' => $t['max'],
            'avg_ms' => $t['count'] - $t['failed'] > 0 ? (int) round($t['ms'] / max(1, $t['count'] - $t['failed'])) : null,
        ], array_slice($top, 0, 10));

        return [
            'ready' => $ready,
            'connection' => $connection,
            'driver' => $driver,
            'sizes' => $driver === 'sync' ? null : $this->sizes($connection, $config, array_keys($byQueue), $now),
            'failed_total' => $this->safe(fn (): int => $this->queues->failed()->count(), 0),
            'workers_alive' => $ready ? $this->safe(fn (): int => $this->workersTable()->where('last_seen', '>=', $now - self::ALIVE)->count(), 0) : 0,
            'window' => [
                'runs' => $runs,
                'processed' => $processed,
                'failed' => $failedRuns,
                'fail_rate' => $runs > 0 ? round($failedRuns / $runs * 100, 1) : 0,
                'avg_ms' => $processed > 0 ? (int) round(array_sum($durations) / $processed) : null,
                'p95_ms' => $processed > 0 ? $durations[(int) floor(($processed - 1) * 0.95)] : null,
                'avg_wait_ms' => $waits !== [] ? (int) round(array_sum($waits) / count($waits)) : null,
            ],
            # Минуты от самой старой к текущей.
            'throughput' => array_map(static fn (int $i): array => ['ago' => $i] + $minutes[$i], range(59, 0)),
            'top' => $top,
            'queues' => $byQueue,
        ];
    }

    /**
     * Размеры очередей. Для database: ждут / отложено / в работе по таблице jobs; для остальных драйверов size().
     *
     * @param array<string, mixed> $config
     * @param list<string> $seen
     * @return array{pending: int, delayed: int, reserved: int, queues: list<array<string, mixed>>}
     */
    private function sizes(string $connection, array $config, array $seen, int $now): array
    {
        $names = array_values(array_unique(array_merge([$this->queues->defaultQueue($connection)], array_map('strval', $seen))));
        $list = [];
        $pending = $delayed = $reserved = 0;

        if (($config['driver'] ?? '') === 'database') {
            $table = fn (): Builder => $this->db->connection($config['connection'] ?? null)->table((string) ($config['table'] ?? 'jobs'));

            $pending = $this->safe(fn (): int => $table()->whereNull('reserved_at')->where('available_at', '<=', $now)->count(), 0);
            $delayed = $this->safe(fn (): int => $table()->whereNull('reserved_at')->where('available_at', '>', $now)->count(), 0);
            $reserved = $this->safe(fn (): int => $table()->whereNotNull('reserved_at')->count(), 0);

            # Очереди, в которых что-то лежит прямо сейчас, но истории ещё нет.
            foreach ($this->safe(fn (): array => $table()->distinct()->select('queue')->limit(50)->get(), []) as $row) {
                $names[] = (string) $row['queue'];
            }

            $names = array_values(array_unique($names));
        }

        $driver = $this->queues->connection($connection);

        foreach (array_slice($names, 0, 30) as $name) {
            $size = $this->safe(static fn (): int => $driver->size($name), 0);
            $list[] = ['name' => $name, 'size' => $size];
            ($config['driver'] ?? '') !== 'database' && $pending += $size;
        }

        return ['pending' => $pending, 'delayed' => $delayed, 'reserved' => $reserved, 'queues' => $list];
    }

    /** @return array<string, mixed> */
    private function connectionConfig(): array
    {
        try {
            return $this->queues->connectionConfig();
        } catch (Throwable) {
            return [];
        }
    }

    private function jobsTable(): Builder
    {
        return $this->db->connection($this->monitor['connection'] ?? null)->table('queue_monitor_jobs');
    }

    private function workersTable(): Builder
    {
        return $this->db->connection($this->monitor['connection'] ?? null)->table('queue_monitor_workers');
    }

    private function failedTable(): Builder
    {
        $config = (array) config('queue.failed', []);

        return $this->db->connection($config['connection'] ?? null)->table((string) ($config['table'] ?? 'failed_jobs'));
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @param T $default
     * @return T
     */
    private function safe(callable $fn, mixed $default): mixed
    {
        try {
            return $fn();
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * @param callable(): array<string, mixed> $build
     * @return array<string, mixed>
     */
    private function cached(string $key, float $ttl, callable $build): array
    {
        $now = microtime(true);

        if (isset(self::$cache[$key]) && $now - self::$cache[$key][0] < $ttl) {
            return self::$cache[$key][1];
        }

        return (self::$cache[$key] = [$now, $build()])[1];
    }
}
