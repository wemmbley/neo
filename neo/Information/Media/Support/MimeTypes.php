<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

/**
 * Доверенное соответствие mime => расширения. Намеренно короткое: всё, чего здесь нет,
 * считается «неизвестным типом» и проходит дополнительные проверки расширения (см. FileName).
 *
 * Первое расширение в списке основное: именно оно получает файл, если имя от клиента ему не соответствует.
 */
final class MimeTypes
{
    private const MAP = [
        'image/jpeg' => ['jpg', 'jpeg', 'jpe'],
        'image/png' => ['png'],
        'image/gif' => ['gif'],
        'image/webp' => ['webp'],
        'image/avif' => ['avif'],
        'image/bmp' => ['bmp'],
        'image/tiff' => ['tiff', 'tif'],
        'image/x-icon' => ['ico'],
        'image/vnd.microsoft.icon' => ['ico'],
        'image/heic' => ['heic'],
        'application/pdf' => ['pdf'],
        'text/plain' => ['txt', 'text', 'log', 'md', 'csv'],
        'text/csv' => ['csv'],
        'application/json' => ['json'],
        'application/rtf' => ['rtf'],
        'text/rtf' => ['rtf'],
        'application/zip' => ['zip', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'],
        'application/gzip' => ['gz'],
        'application/x-gzip' => ['gz'],
        'application/x-7z-compressed' => ['7z'],
        'application/vnd.rar' => ['rar'],
        'application/x-rar' => ['rar'],
        'application/x-tar' => ['tar'],
        'application/msword' => ['doc'],
        'application/vnd.ms-excel' => ['xls'],
        'application/vnd.ms-powerpoint' => ['ppt'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
        'application/vnd.oasis.opendocument.text' => ['odt'],
        'application/vnd.oasis.opendocument.spreadsheet' => ['ods'],
        'application/vnd.oasis.opendocument.presentation' => ['odp'],
        'audio/mpeg' => ['mp3'],
        'audio/wav' => ['wav'],
        'audio/x-wav' => ['wav'],
        'audio/ogg' => ['ogg', 'oga'],
        'audio/flac' => ['flac'],
        'audio/aac' => ['aac'],
        'audio/mp4' => ['m4a'],
        'video/mp4' => ['mp4', 'm4v'],
        'video/webm' => ['webm'],
        'video/quicktime' => ['mov'],
        'video/ogg' => ['ogv'],
        'video/x-matroska' => ['mkv'],
        'video/x-msvideo' => ['avi'],
    ];

    /** @return list<string> */
    public static function extensionsFor(string $mime): array
    {
        return self::MAP[strtolower($mime)] ?? [];
    }

    public static function primaryExtension(string $mime): ?string
    {
        return self::extensionsFor($mime)[0] ?? null;
    }

    /** Тип для показа в интерфейсе: image, video, audio, pdf, document, archive, text или other. */
    public static function type(?string $mime): string
    {
        $mime = strtolower((string) $mime);

        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            $mime === 'application/pdf' => 'pdf',
            $mime === 'text/plain', $mime === 'text/csv', $mime === 'application/json' => 'text',
            in_array($mime, ['application/zip', 'application/gzip', 'application/x-gzip', 'application/x-7z-compressed', 'application/vnd.rar', 'application/x-rar', 'application/x-tar'], true) => 'archive',
            str_starts_with($mime, 'application/vnd.') || str_starts_with($mime, 'application/ms') || str_contains($mime, 'rtf') => 'document',
            default => 'other',
        };
    }
}
