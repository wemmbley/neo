<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Monitor;

use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Queue\ReservedJob;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Query\Builder;
use Throwable;

/**
 * Записывает ход работы очереди для мониторинга (Admin → Мониторинг → Очереди).
 *
 * Слушает события Worker (queue.job.*, queue.worker.*) и ведёт две таблицы:
 *   queue_monitor_jobs     по одной строке на попытку: пишется ОДИН раз, когда попытка закончилась;
 *   queue_monitor_workers  последнее сердцебиение воркера (upsert).
 *
 * Работает только в процессе воркера (`serve:queue`): HTTP-запросы приложения его не касаются.
 * Любая ошибка записи гасится: мониторинг не имеет права ронять обработку задач.
 */
final class QueueRecorder
{
    /** @var array{name: string, uuid: ?string, wait: ?int, at: float, worker: string}|null */
    private ?array $running = null;

    private int $lastPrune = 0;

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly array $config = [],
    ) {}

    public function listen(Dispatcher $events): void
    {
        $events->listen('queue.job.processing', fn (string $name, ReservedJob $job, string $connection, array $envelope, string $worker) => $this->started($name, $envelope, $worker));
        $events->listen('queue.job.processed', fn (string $name, ReservedJob $job, string $connection, int $ms) => $this->finished('processed', $name, $job, $connection, $ms, null));
        $events->listen('queue.job.retrying', fn (string $name, ReservedJob $job, string $connection, Throwable $e, int $delay, int $ms) => $this->finished('retrying', $name, $job, $connection, $ms, $e));
        $events->listen('queue.job.failed', fn (string $name, Throwable $e, ReservedJob $job, string $connection, int $ms) => $this->finished('failed', $name, $job, $connection, $ms, $e));
        $events->listen('queue.worker.beat', fn (array $worker) => $this->beat($worker));
        $events->listen('queue.worker.stopped', fn (string $id) => $this->stopped($id));
    }

    /** @param array<string, mixed> $envelope */
    private function started(string $name, array $envelope, string $worker): void
    {
        $created = isset($envelope['created']) ? (int) $envelope['created'] : null;

        $this->running = [
            'name' => $name,
            'uuid' => isset($envelope['uuid']) ? (string) $envelope['uuid'] : null,
            'wait' => $created === null ? null : max(0, (int) ((microtime(true) - $created) * 1000)),
            'at' => microtime(true),
            'worker' => $worker,
        ];
    }

    private function finished(string $status, string $name, ReservedJob $job, string $connection, int $ms, ?Throwable $e): void
    {
        $run = $this->running;
        $this->running = null;
        $now = time();

        try {
            $this->table('queue_monitor_jobs')->insert([
                'uuid' => $run['uuid'] ?? null,
                'connection' => mb_substr($connection, 0, 120),
                'queue' => mb_substr($job->queue, 0, 120),
                'name' => mb_substr($name, 0, 255),
                'status' => $status,
                'attempts' => $job->attempts,
                'wait_ms' => $run['wait'] ?? null,
                'duration_ms' => $ms,
                'worker' => $run['worker'] ?? null,
                'error' => $e === null ? null : mb_substr($e::class . ': ' . $e->getMessage(), 0, 1000),
                'started_at' => max(0, $now - (int) ceil($ms / 1000)),
                'finished_at' => $now,
            ]);
        } catch (Throwable) {
            # История необязательна: задача уже выполнена.
        }
    }

    /** @param array<string, mixed> $worker */
    private function beat(array $worker): void
    {
        try {
            $now = time();

            $this->table('queue_monitor_workers')->upsert([[
                'id' => (string) $worker['id'],
                'pid' => (int) $worker['pid'],
                'host' => (string) $worker['host'],
                'connection' => (string) $worker['connection'],
                'queues' => (string) $worker['queues'],
                'status' => (string) $worker['status'],
                'current' => $worker['current'] === null ? null : mb_substr((string) $worker['current'], 0, 255),
                'started_at' => (int) $worker['started_at'],
                'last_seen' => $now,
                'processed' => (int) $worker['processed'],
                'failed' => (int) $worker['failed'],
                'memory' => (int) $worker['memory'],
            ]], ['id']);

            $this->prune($now);
        } catch (Throwable) {
            # Мониторинг не должен мешать воркеру.
        }
    }

    private function stopped(string $id): void
    {
        try {
            $this->table('queue_monitor_workers')->where('id', $id)->delete();
        } catch (Throwable) {
        }
    }

    /** Чистка истории: не чаще раза в 10 минут, одним запросом на таблицу. */
    private function prune(int $now): void
    {
        if ($now - $this->lastPrune < 600) {
            return;
        }

        $this->lastPrune = $now;
        $hours = max(1, (int) ($this->config['retention_hours'] ?? 72));

        $this->table('queue_monitor_jobs')->where('started_at', '<', $now - $hours * 3600)->delete();
        $this->table('queue_monitor_workers')->where('last_seen', '<', $now - 3600)->delete();
    }

    private function table(string $table): Builder
    {
        return $this->db->connection($this->config['connection'] ?? null)->table($table);
    }
}
