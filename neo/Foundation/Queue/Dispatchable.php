<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

/**
 * Статические `dispatch()` и `dispatchSync()` для класса задачи.
 * Аргументы передаются в конструктор задачи.
 */
trait Dispatchable
{
    public static function dispatch(mixed ...$arguments): PendingDispatch
    {
        return new PendingDispatch(new static(...$arguments));
    }

    public static function dispatchIf(bool $condition, mixed ...$arguments): ?PendingDispatch
    {
        return $condition ? static::dispatch(...$arguments) : null;
    }

    /** Выполняет задачу прямо сейчас в этом процессе, очередь не используется. */
    public static function dispatchSync(mixed ...$arguments): void
    {
        kernel(QueueManager::class)->runNow(new static(...$arguments));
    }
}
