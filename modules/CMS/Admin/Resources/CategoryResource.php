<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\CMS\Models\Taxonomy;

/** Категории: вертикальная (иерархичная) таксономия. */
class CategoryResource extends TermResource
{
    public static ?string $slug = 'categories';
    public static int $order = 20;

    protected static function taxonomy(): string
    {
        return Taxonomy::CATEGORY;
    }

    protected static function prefix(): string
    {
        return 'category';
    }
}
