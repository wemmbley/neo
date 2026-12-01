<?php

declare(strict_types=1);

namespace Neo\Information\Media\Events;

use Neo\Information\Media\Models\Media;

/** Запись удалена. `$filesDeleted = false`: часть файлов осталась на диске (их уберёт `media:clean`). */
final class MediaDeleted
{
    public function __construct(
        public readonly Media $media,
        public readonly bool $filesDeleted = true,
    ) {}
}
