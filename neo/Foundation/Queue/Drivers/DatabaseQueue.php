<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Drivers;

use Neo\Foundation\Queue\ReservedJob;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Query\Builder;

/**
 * Драйвер «database»: постоянная очередь в таблице `jobs` (по умолчанию).
 *
 * Берёт задачу без блокировок строк, поэтому работает одинаково на SQLite и MySQL и безопасен
 * при нескольких воркерах: задача «захватывается» условным UPDATE (reserved_at IS NULL), и тот,
 * у кого UPDATE затронул ровно одну строку, становится владельцем.
 *
 * Если воркер умер посреди задачи, она вернётся в очередь по истечении `retry_after` секунд.
 * Значение должно быть больше самого долгого `timeout` задач.
 */
final class DatabaseQueue implements QueueDriver
{
    private int $lastReclaim = 0;

    /** @param array<string, mixed> $config table, connection, retry_after */
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly array $config = [],
    ) {}

    public function push(string $payload, string $queue, int $delay = 0): string|int
    {
        $now = time();

        return $this->table()->insertGetId([
            'queue' => $queue,
            'payload' => $payload,
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $now + max(0, $delay),
            'created_at' => $now,
        ]);
    }

    public function pop(array $queues, int $wait = 0): ?ReservedJob
    {
        $now = time();
        $this->reclaim($now);

        foreach ($queues as $queue) {
            # Несколько попыток: параллельный воркер мог перехватить кандидата между SELECT и UPDATE.
            for ($try = 0; $try < 5; $try++) {
                $row = $this->table()
                    ->where('queue', $queue)
                    ->whereNull('reserved_at')
                    ->where('available_at', '<=', $now)
                    ->orderBy('id')
                    ->first();

                if ($row === null) {
                    break;
                }

                $claimed = $this->table()
                    ->where('id', $row['id'])
                    ->whereNull('reserved_at')
                    ->increment('attempts', 1, ['reserved_at' => $now]);

                if ($claimed === 1) {
                    return new ReservedJob($row['id'], (string) $queue, (string) $row['payload'], (int) $row['attempts'] + 1);
                }
            }
        }

        return null;
    }

    public function ack(ReservedJob $job): void
    {
        $this->table()->where('id', $job->id)->delete();
    }

    public function release(ReservedJob $job, int $delay = 0): void
    {
        $this->table()->where('id', $job->id)->update([
            'reserved_at' => null,
            'available_at' => time() + max(0, $delay),
        ]);
    }

    public function size(string $queue): int
    {
        return $this->table()->where('queue', $queue)->whereNull('reserved_at')->count();
    }

    public function clear(string $queue): int
    {
        return $this->table()->where('queue', $queue)->whereNull('reserved_at')->delete();
    }

    public function waits(): bool
    {
        return false;
    }

    public function daemon(): void {}

    /** Возвращает в очередь задачи, зависшие у умерших воркеров. Не чаще раза в 5 секунд. */
    private function reclaim(int $now): void
    {
        if ($now - $this->lastReclaim < 5) {
            return;
        }

        $this->lastReclaim = $now;
        $retryAfter = max(1, (int) ($this->config['retry_after'] ?? 90));

        $this->table()
            ->whereNotNull('reserved_at')
            ->where('reserved_at', '<=', $now - $retryAfter)
            ->update(['reserved_at' => null]);
    }

    private function table(): Builder
    {
        return $this->db
            ->connection($this->config['connection'] ?? null)
            ->table((string) ($this->config['table'] ?? 'jobs'));
    }
}
