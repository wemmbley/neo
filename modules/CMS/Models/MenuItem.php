<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Пункт меню. */
#[DB(table: 'menu_items', timestamps: true)]
class MenuItem extends Model
{
    public const TYPES = ['internal', 'external', 'taxonomy', 'resource', 'custom'];
    public const TARGETS = ['_self', '_blank'];
    public const VISIBILITY = ['all', 'guests', 'auth', 'hidden'];

    #[PrimaryKey]
    public int $id;

    #[Column('menu_id')]
    public int $menuId = 0;

    #[Column('parent_id')]
    public ?int $parentId = null;

    public int $position = 0;
    public string $type = 'custom';
    public string $title = '';
    public ?string $url = null;
    public ?string $ref = null;
    public string $target = '_self';

    #[Column('css_classes')]
    public ?string $cssClasses = null;

    #[Column('css_id')]
    public ?string $cssId = null;

    public ?string $icon = null;
    public string $visibility = 'all';

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;
}
