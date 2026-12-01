<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Media\Models\Media;

/**
 * `{prefix}ab/cd/{uuid}/`: пути нельзя перебрать по возрастанию id,
 * а каталоги равномерно распределены. Подходит для публичных дисков.
 */
final class UuidPathGenerator extends DefaultPathGenerator
{
    protected function key(Media $media): string
    {
        $uuid = str_replace('-', '', (string) $media->uuid);

        return substr($uuid, 0, 2) . '/' . substr($uuid, 2, 2) . '/' . $media->uuid;
    }
}
