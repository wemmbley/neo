<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Modules\CMS\Observers\MenuObserver;
use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\ObservedBy;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Меню сайта (main, footer ...). Пункты лежат в menu_items и удаляются вместе с меню. */
#[ObservedBy(MenuObserver::class)]
#[DB(table: 'menus', timestamps: true)]
class Menu extends Model
{
    #[PrimaryKey]
    public int $id;

    public string $name = '';
    public string $slug = '';

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;
}
