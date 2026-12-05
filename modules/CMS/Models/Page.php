<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Modules\CMS\Observers\ContentObserver;
use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\ObservedBy;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Attributes\SoftDeletes;
use Neo\Information\Persistence\ORM\Model;

/**
 * Страница. Всегда привязана к Blade-файлу темы: src/UI/Themes/{тема}/Pages/{template}.blade.php.
 * Дополнительные поля, которые добавил ресурс (app/Admin/CMS/Resources), лежат в data (JSON) и доступны в Blade как $page->имя.
 */
#[SoftDeletes]
#[ObservedBy(ContentObserver::class)]
#[DB(table: 'pages', timestamps: true)]
class Page extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const STATUSES = Status::ALL;

    /** Поля, изменения которых попадают в ревизии. */
    public const REVISIONED = ['title', 'slug', 'excerpt', 'status', 'published_at'];

    #[PrimaryKey]
    public int $id;

    public string $title = '';
    public string $slug = '';

    /** Имя Blade-файла без расширения, с заглавной буквы: About → Pages/About.blade.php. Задаётся при создании и не меняется. */
    public string $template = '';

    public ?string $excerpt = null;
    public string $status = Status::DRAFT;

    #[Column('published_at')]
    public ?string $publishedAt = null;

    /** Значения дополнительных полей ресурса (JSON). */
    public ?string $data = null;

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

    public function isVisible(?int $now = null): bool
    {
        return Status::visible($this->status, $this->publishedAt, $now);
    }

    /** @return array<string, mixed> */
    public function extra(): array
    {
        $decoded = json_decode((string) $this->data, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('preview_image')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(240, 160)->format('webp')->performOnCollections('preview_image');
    }
}
