<?php

declare(strict_types=1);

namespace App\Database\Models;

use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\Hidden;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Attributes\SoftDeletes;
use Neo\Information\Persistence\ORM\Model;

/**
 * Демо-модель: по колонке на каждый тип поля админки и три коллекции Media.
 * Нужна только для ShowcaseResource; можно удалить вместе с ним и миграцией Showcases.
 */
#[SoftDeletes]
class Showcase extends Model implements HasMedia
{
    use InteractsWithMedia;

    #[PrimaryKey]
    public int $id;

    public string $title = '';
    public ?string $email = null;
    public ?string $website = null;
    public ?string $summary = null;
    public ?string $body = null;
    public ?float $price = null;
    public int $quantity = 0;

    #[Column('is_active')]
    public bool $isActive = true;

    #[Column('is_featured')]
    public bool $isFeatured = false;

    #[Column('verified_at')]
    public ?string $verifiedAt = null;

    #[Column('release_date')]
    public ?string $releaseDate = null;

    #[Column('starts_at')]
    public ?string $startsAt = null;

    #[Column('brand_color')]
    public ?string $brandColor = null;

    public string $status = 'draft';

    #[Column('author_id')]
    public ?int $authorId = null;

    public ?string $categories = null;
    public ?string $tags = null;
    public ?string $features = null;
    public ?string $photos = null;

    #[Hidden]
    public ?string $secret = null;

    #[Column('legacy_image')]
    public ?string $legacyImage = null;

    #[Column('legacy_file')]
    public ?string $legacyFile = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    #[Column('deleted_at')]
    public ?string $deletedAt = null;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
        $this->addMediaCollection('gallery')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp'])->onlyKeepLatest(12);
        $this->addMediaCollection('attachments')->acceptsMimeTypes(['application/pdf', 'application/zip', 'text/plain']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(240, 160)->format('webp')->performOnCollections('cover', 'gallery');
    }
}
