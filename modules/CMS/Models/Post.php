<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Modules\CMS\Observers\PostObserver;
use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\ObservedBy;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Attributes\SoftDeletes;
use Neo\Information\Persistence\ORM\Model;

/**
 * Запись. Структура страницы берётся из базового шаблона cms::Post (его можно переопределить в теме),
 * в отличие от Page Blade у записи не редактируется.
 */
#[SoftDeletes]
#[ObservedBy(PostObserver::class)]
class Post extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const SCHEDULED = 'scheduled';
    public const ARCHIVED = 'archived';

    public const STATUSES = [self::DRAFT, self::PUBLISHED, self::SCHEDULED, self::ARCHIVED];

    /** Поля, изменения которых попадают в ревизии. */
    public const REVISIONED = ['title', 'slug', 'excerpt', 'description', 'status', 'published_at'];

    #[PrimaryKey]
    public int $id;

    public string $title = '';
    public string $slug = '';
    public ?string $excerpt = null;
    public ?string $description = null;
    public string $status = self::DRAFT;

    #[Column('published_at')]
    public ?string $publishedAt = null;

    #[Column('created_by')]
    public ?int $createdBy = null;

    #[Column('updated_by')]
    public ?int $updatedBy = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    #[Column('deleted_at')]
    public ?string $deletedAt = null;

    /**
     * Видна ли запись посетителям. «Запланирована» становится видимой сама, когда наступило published_at:
     * планировщик (cron) для этого не нужен.
     */
    public function isVisible(?int $now = null): bool
    {
        $now ??= time();
        $at = $this->publishedAt !== null ? strtotime($this->publishedAt) : false;

        return match ($this->status) {
            self::PUBLISHED => $at === false || $at <= $now,
            self::SCHEDULED => $at !== false && $at <= $now,
            default => false,
        };
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(240, 160)->format('webp')->performOnCollections('cover');
    }
}
