<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Вид таксономии: category (иерархичная, вертикальная) или tag (плоская, горизонтальная). */
#[DB(table: 'taxonomies', timestamps: true)]
class Taxonomy extends Model
{
    public const CATEGORY = 'category';
    public const TAG = 'tag';

    #[PrimaryKey]
    public int $id;

    public string $code = '';

    #[Column('is_hierarchical')]
    public bool $isHierarchical = false;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    /** Возвращает вид таксономии, создавая его при первом обращении (категории иерархичны, метки плоские). */
    public static function ensure(string $code): self
    {
        $found = static::query()->where('code', $code)->first();

        if ($found instanceof self) {
            return $found;
        }

        $taxonomy = new self();
        $taxonomy->forceFill(['code' => $code, 'is_hierarchical' => $code === self::CATEGORY])->save();

        return $taxonomy;
    }
}
