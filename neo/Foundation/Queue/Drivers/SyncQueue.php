<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Drivers;

use Closure;
use Neo\Foundation\Queue\ReservedJob;

/**
 * Драйвер «sync»: задача выполняется сразу при отправке, в этом же процессе.
 * Удобен для локальной разработки и тестов. Очереди как таковой нет, воркер не нужен.
 */
final class SyncQueue implements QueueDriver
{
    /** @param Closure(string): void $runner выполняет payload */
    public function __construct(private readonly Closure $runner) {}

    public function push(string $payload, string $queue, int $delay = 0): string|int
    {
        ($this->runner)($payload);

        return 0;
    }

    public function pop(array $queues, int $wait = 0): ?ReservedJob
    {
        return null;
    }

    public function ack(ReservedJob $job): void {}

    public function release(ReservedJob $job, int $delay = 0): void {}

    public function size(string $queue): int
    {
        return 0;
    }

    public function clear(string $queue): int
    {
        return 0;
    }

    public function waits(): bool
    {
        return false;
    }

    public function daemon(): void {}
}
