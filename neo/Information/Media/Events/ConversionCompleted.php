<?php

declare(strict_types=1);

namespace Neo\Information\Media\Events;

use Neo\Information\Media\Models\Media;

final class ConversionCompleted
{
    public function __construct(
        public readonly Media $media,
        public readonly string $conversion,
        public readonly string $fileName,
    ) {}
}
