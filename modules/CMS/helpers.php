<?php

declare(strict_types=1);

use Modules\CMS\Services\Menus;
use Modules\CMS\Services\Settings;

if (!function_exists('cms_setting')) {
    /**
     * Настройка CMS: cms_setting('site.site_name', 'Neo'), cms_setting('comments.moderate_all').
     * Для шаблонов темы и страниц.
     */
    function cms_setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (!function_exists('cms_menu')) {
    /**
     * Дерево меню для вывода в теме: cms_menu('main'). Каждый пункт: title, url, target, classes, icon, active, children.
     * Скрытые и недоступные этому посетителю пункты уже убраны. Вывод: @include('cms::Partials.Menu', ['items' => cms_menu('main')]).
     *
     * @return list<array<string, mixed>>
     */
    function cms_menu(string $slug): array
    {
        $user = null;

        try {
            $user = request()->user();
        } catch (\Throwable) {
        }

        return (new Menus())->tree($slug, $user !== null, request()->path());
    }
}
