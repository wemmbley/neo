<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

/**
 * Задача, которую драйвер выдал воркеру и держит «в работе» до ack() или release().
 */
final class ReservedJob
{
    public function __construct(
        public readonly string|int $id,
        public readonly string $queue,
        public readonly string $payload,
        /** Номер текущей попытки (первая выдача = 1). */
        public readonly int $attempts,
    ) {}
}
