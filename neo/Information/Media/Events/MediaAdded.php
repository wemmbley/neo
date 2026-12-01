<?php

declare(strict_types=1);

namespace Neo\Information\Media\Events;

use Neo\Information\Media\Models\Media;

/** Файл сохранён и запись создана (конверсии могут быть ещё в очереди). */
final class MediaAdded
{
    public function __construct(public readonly Media $media) {}
}
