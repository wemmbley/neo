<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/** Вывод детектора о посетителе. Детектор только оценивает, ограничивает уже Gate. */
final class Verdict
{
    public function __construct(
        public readonly bool $suspicious,
        public readonly string $reason = '',
        public readonly int $requests = 0,
        public readonly int $cost = 0,
        public readonly int $heavy = 0,
    ) {}

    public static function clean(): self
    {
        return new self(false);
    }
}
