<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\CMS\Models\Taxonomy;

/** Метки: горизонтальная (плоская) таксономия. */
class TagResource extends TermResource
{
    public static ?string $slug = 'tags';
    public static int $order = 30;

    protected static function taxonomy(): string
    {
        return Taxonomy::TAG;
    }

    protected static function prefix(): string
    {
        return 'tag';
    }
}
