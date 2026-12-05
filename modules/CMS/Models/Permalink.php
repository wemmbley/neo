<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/**
 * Пермалинк: адрес (path) сущности. У сущности может быть много адресов, актуален один (is_current).
 * Остальные остаются навсегда и отвечают 308 на актуальный.
 */
#[DB(table: 'permalinks', timestamps: false)]
class Permalink extends Model
{
    #[PrimaryKey]
    public int $id;

    public string $path = '';

    #[Column('permalinkable_type')]
    public string $permalinkableType = '';

    #[Column('permalinkable_id')]
    public int $permalinkableId = 0;

    #[Column('is_current')]
    public bool $isCurrent = true;

    #[Column('created_at')]
    public ?string $createdAt = null;
}
