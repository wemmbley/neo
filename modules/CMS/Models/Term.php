<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Attributes\SoftDeletes;
use Neo\Information\Persistence\ORM\Model;

/** Термин таксономии: категория или метка. Изображение: Media, коллекция image. */
#[SoftDeletes]
#[DB(table: 'terms', timestamps: true)]
class Term extends Model implements HasMedia
{
    use InteractsWithMedia;

    #[PrimaryKey]
    public int $id;

    #[Column('taxonomy_id')]
    public int $taxonomyId = 0;

    #[Column('parent_id')]
    public ?int $parentId = null;

    public string $name = '';
    public string $slug = '';
    public ?string $description = null;
    public int $sort = 0;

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

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(240, 160)->format('webp')->performOnCollections('image');
    }
}
