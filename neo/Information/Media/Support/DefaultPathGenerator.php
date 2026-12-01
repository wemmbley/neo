<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Media\Contracts\PathGenerator;
use Neo\Information\Media\Models\Media;

/**
 * `{prefix}{id}/` и `{prefix}{id}/conversions/` (как в spatie/laravel-medialibrary).
 *
 * Каталог принадлежит одной записи, поэтому его можно удалять целиком, а `media:clean`
 * находит каталоги-сироты по числовому имени.
 */
class DefaultPathGenerator implements PathGenerator
{
    public function __construct(protected readonly string $prefix = '') {}

    public function path(Media $media): string
    {
        return $this->normalizedPrefix() . $this->key($media) . '/';
    }

    public function pathForConversions(Media $media): string
    {
        return $this->path($media) . 'conversions/';
    }

    /** Имя каталога записи. */
    protected function key(Media $media): string
    {
        return (string) $media->getKey();
    }

    private function normalizedPrefix(): string
    {
        $prefix = trim(str_replace('\\', '/', $this->prefix), '/');

        return $prefix === '' ? '' : $prefix . '/';
    }
}
