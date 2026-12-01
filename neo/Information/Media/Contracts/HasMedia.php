<?php

declare(strict_types=1);

namespace Neo\Information\Media\Contracts;

use Neo\Information\Media\Collections\MediaCollection;
use Neo\Information\Media\Conversions\Conversion;
use Neo\Information\Media\Models\Media;
use Neo\Information\Media\Support\FileAdder;

/**
 * Модель, к которой можно прикрепить файлы. Реализуется трейтом
 * {@see \Neo\Information\Media\Concerns\InteractsWithMedia}.
 */
interface HasMedia
{
    /** Значение первичного ключа модели (его даёт Model). */
    public function getKey(): mixed;

    /** @param string|\SplFileInfo|\Neo\Information\Persistence\Storage\Contracts\UploadedFileContract $file */
    public function addMedia(mixed $file): FileAdder;

    /** Описание коллекции или null, если коллекция не объявлена (тогда действуют умолчания). */
    public function getMediaCollection(string $name): ?MediaCollection;

    /**
     * Конверсии, объявленные моделью для данного файла.
     *
     * @return list<Conversion>
     */
    public function getMediaConversions(?Media $media = null): array;

    /** Сбросить кеш загруженных медиа (после правок в обход модели). */
    public function flushMediaCache(): static;

    /** false = при удалении модели файлы удаляются; true = остаются. */
    public function shouldDeletePreservingMedia(): bool;
}
