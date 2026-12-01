<?php

declare(strict_types=1);

namespace Neo\Information\Search\Query;

/**
 * Один найденный документ: ключ записи, язык найденного текста и оценка релевантности.
 */
final readonly class Hit
{
    public function __construct(
        public string $key,
        public string $language,
        public float $score,
    ) {}
}
