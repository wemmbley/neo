<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Media\Collections\MediaCollection;
use Neo\Information\Media\Exceptions\CollectionRejectedFile;
use Neo\Information\Media\Exceptions\FileDoesNotExist;
use Neo\Information\Media\Exceptions\FileIsTooBig;
use Neo\Information\Media\Exceptions\FileTypeNotAllowed;
use Neo\Information\Media\MediaManager;

/**
 * Проверки файла до записи: размер, тип по содержимому, правила коллекции, имя.
 * Их использует FileAdder, а также формы (админка), которым нужно показать ошибку до сохранения модели.
 */
final class MediaGuard
{
    /**
     * Полная проверка файла для коллекции. Ничего не пишет.
     *
     * @return array{mime: string, size: int, fileName: string} тип по содержимому, размер и итоговое имя файла
     *
     * @throws FileDoesNotExist|FileIsTooBig|FileTypeNotAllowed|CollectionRejectedFile
     */
    public static function inspect(
        MediaManager $manager,
        ?MediaCollection $collection,
        string $collectionName,
        string $path,
        string $desiredName,
    ): array {
        if (!is_file($path) || !is_readable($path)) {
            throw FileDoesNotExist::at($path);
        }

        $size = (int) filesize($path);
        $mime = self::detectMime($path);

        self::validate($manager, $collection, $collectionName, $path, $size, $mime);

        return [
            'mime' => $mime,
            'size' => $size,
            'fileName' => FileName::make($desiredName, $mime, $manager->deniedExtensions()),
        ];
    }

    /** Тип по СОДЕРЖИМОМУ файла (finfo). */
    public static function detectMime(string $path): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }

    /** @throws FileIsTooBig|FileTypeNotAllowed|CollectionRejectedFile */
    public static function validate(
        MediaManager $manager,
        ?MediaCollection $collection,
        string $collectionName,
        string $path,
        int $size,
        string $mime,
    ): void {
        $limit = $manager->maxFileSize();

        if ($limit !== null && $size > $limit) {
            throw FileIsTooBig::limit($size, $limit);
        }

        if ($collection?->maxFileSize !== null && $size > $collection->maxFileSize) {
            throw CollectionRejectedFile::for($collectionName, "размер {$size} байт больше лимита {$collection->maxFileSize}.");
        }

        if (in_array(strtolower($mime), $manager->deniedMimeTypes(), true)) {
            throw FileTypeNotAllowed::mime($mime);
        }

        if ($collection !== null && !$collection->acceptsMime($mime)) {
            throw CollectionRejectedFile::for($collectionName, "тип [{$mime}] не разрешён.");
        }

        if ($collection?->acceptsFile !== null && ($collection->acceptsFile)($path, $mime, $size) !== true) {
            throw CollectionRejectedFile::for($collectionName, 'файл не прошёл проверку acceptsFile().');
        }
    }
}
