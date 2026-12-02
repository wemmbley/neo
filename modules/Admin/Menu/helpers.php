<?php

declare(strict_types=1);

use Modules\Admin\Menu\Svg;

if (!function_exists('svg')) {
    /** Иконка из готовой разметки: `MenuItem::make('Роли', RoleResource::class)->icon(svg('<svg>...</svg>'))`. */
    function svg(string $markup): Svg
    {
        return new Svg($markup);
    }
}
