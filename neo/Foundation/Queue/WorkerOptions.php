<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

/**
 * Настройки воркера-демона (флаги `php cli serve:queue`).
 */
final class WorkerOptions
{
    public function __construct(
        /** Пауза при пустой очереди, секунды (для брокера это срок ожидания на его стороне). */
        public readonly int $sleep = 3,
        /** Переопределить число попыток для всех задач (0 = как задано в задаче). */
        public readonly int $tries = 0,
        /** Остановиться после N задач (0 = без лимита). */
        public readonly int $maxJobs = 0,
        /** Остановиться через N секунд работы (0 = без лимита). */
        public readonly int $maxTime = 0,
        /** Остановиться, если процесс занял больше N МБ (0 = без лимита). */
        public readonly int $memory = 128,
        /** Выйти, когда очередь опустела. */
        public readonly bool $stopWhenEmpty = false,
        /** Выполнить одну задачу и выйти. */
        public readonly bool $once = false,
    ) {}
}
