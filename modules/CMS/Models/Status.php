<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

/** Статусы записей и страниц. */
final class Status
{
    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const SCHEDULED = 'scheduled';
    public const ARCHIVED = 'archived';

    public const ALL = [self::DRAFT, self::PUBLISHED, self::SCHEDULED, self::ARCHIVED];

    /**
     * Видна ли сущность посетителям. «Запланирована» становится видимой сама, когда наступило published_at:
     * планировщик (cron) для этого не нужен.
     */
    public static function visible(string $status, ?string $publishedAt, ?int $now = null): bool
    {
        $now ??= time();
        $at = $publishedAt !== null && $publishedAt !== '' ? strtotime($publishedAt) : false;

        return match ($status) {
            self::PUBLISHED => $at === false || $at <= $now,
            self::SCHEDULED => $at !== false && $at <= $now,
            default => false,
        };
    }
}
