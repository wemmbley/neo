<?php

declare(strict_types=1);

namespace Neo\Information\Media\Contracts;

use Neo\Information\Media\Models\Media;

/**
 * Где на диске лежат файлы медиа. Пути относительные, с «/» на конце.
 *
 * Требования: путь должен быть уникален для каждой записи (иначе файлы перезапишут
 * друг друга) и не зависеть от изменяемых полей (имя файла и коллекция
 * в нём использоваться не должны).
 */
interface PathGenerator
{
    /** Каталог оригинала: `42/`. */
    public function path(Media $media): string;

    /** Каталог конверсий: `42/conversions/`. */
    public function pathForConversions(Media $media): string;
}
