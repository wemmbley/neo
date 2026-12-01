<?php

declare(strict_types=1);

namespace Neo\Information\Media\Events;

use Neo\Information\Media\Models\Media;

/** Конверсия не получилась. Исходный файл и остальные конверсии не затронуты. */
final class ConversionFailed
{
    public function __construct(
        public readonly Media $media,
        public readonly string $conversion,
        public readonly \Throwable $error,
    ) {}
}
