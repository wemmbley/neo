<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** SEO-метаданные сущности (полиморфно). locale = NULL у мастер-языка. */
#[DB(table: 'seo_meta', timestamps: true)]
class SeoMeta extends Model
{
    #[PrimaryKey]
    public int $id;

    #[Column('seoable_type')]
    public string $seoableType = '';

    #[Column('seoable_id')]
    public int $seoableId = 0;

    public ?string $locale = null;
    public ?string $title = null;
    public ?string $description = null;
    public ?string $canonical = null;
    public ?string $robots = null;

    #[Column('og_title')]
    public ?string $ogTitle = null;

    #[Column('og_description')]
    public ?string $ogDescription = null;

    #[Column('og_image')]
    public ?string $ogImage = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;
}
