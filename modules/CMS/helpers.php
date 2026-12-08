<?php

declare(strict_types=1);

use Modules\CMS\Services\Locales;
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

        $tree = (new Menus())->tree($slug, $user !== null, '/' . trim(Locales::split(request()->path())[1], '/'), Locales::current());
        $prefix = Locales::prefix();

        if ($prefix === '') {
            return $tree;
        }

        # На языке перевода внутренние адреса получают его префикс; внешние (http://, mailto:) остаются как есть.
        $localize = static function (array $items) use (&$localize, $prefix): array {
            foreach ($items as &$item) {
                str_starts_with((string) $item['url'], '/') && !str_starts_with((string) $item['url'], '//')
                    && $item['url'] = $item['url'] === '/' ? $prefix : $prefix . $item['url'];
                $item['children'] = $localize($item['children']);
            }

            return $items;
        };

        return $localize($tree);
    }
}

if (!function_exists('cms_home')) {
    /**
     * Главная сайта: лента записей по 10 с пагинацией. Для маршрута приложения: Route::get('/', fn () => cms_home()).
     * Если CMS выключена, отдаёт 404.
     */
    function cms_home(): mixed
    {
        return kernel(\Modules\CMS\Http\PublicController::class)->home(request());
    }
}

if (!function_exists('cms_adminbar')) {
    /** Админбар для вошедшего администратора (пусто для остальных и при CMS_ADMINBAR=false): {!! cms_adminbar() !!} в теме. */
    function cms_adminbar(?\Neo\Information\Persistence\ORM\Model $entity = null): string
    {
        return \Modules\CMS\Services\Adminbar::render($entity);
    }
}
