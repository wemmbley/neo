<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/**
 * Файл медиабиблиотеки: владелец Media (коллекция file, один файл). Лежит в папке folder_id (null: корень).
 * Сюда же в будущем попадут файлы, загруженные посетителями (например, из комментариев): они кладутся в папку uploads.
 */
#[DB(table: 'media_items', timestamps: true)]
class MediaItem extends Model implements HasMedia
{
    use InteractsWithMedia;

    #[PrimaryKey]
    public int $id;

    #[Column('folder_id')]
    public ?int $folderId = null;

    public ?string $title = null;
    public ?string $alt = null;

    #[Column('created_by')]
    public ?int $createdBy = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(320, 240)->format('webp')->performOnCollections('file');
    }
}
