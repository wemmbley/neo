<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Admin\Resources\PageResource;
use Modules\CMS\Admin\Resources\PostResource;
use Neo\Information\Persistence\ORM\Model;

/**
 * Админбар на сайте для вошедшего администратора (как в WordPress): панель сверху с переходом в админку, быстрым «Добавить»,
 * «Изменить запись/страницу» и выходом. Включён по умолчанию; выключить: CMS_ADMINBAR=false в .env (config cms.adminbar.enabled).
 *
 * Оформление зависит от темы админки пользователя (Gutenberg или Light, выбор в верхней панели админки).
 *
 * Подстановка. Каждая часть (Bar — разметка, Style — стили) ищется по очереди, побеждает первый найденный файл
 * (корень тем: src/UI/Themes, {Тема} — активная тема сайта, {Админтема} — Gutenberg или Light):
 *
 *   src/UI/Themes/{Тема}/Adminbar/{Админтема}/Bar.blade.php
 *   src/UI/Themes/{Тема}/Adminbar/Bar.blade.php
 *   src/UI/Themes/Adminbar/{Админтема}/Bar.blade.php
 *   src/UI/Themes/Adminbar/Bar.blade.php
 *   встроенный: modules/CMS/Views/Adminbar/Bar.blade.php
 *
 * Достаточно положить один файл (например, только Style.blade.php), остальное останется встроенным.
 * В шаблоны приходит $bar: theme, adminUrl, siteName, user{name,email}, edit{url,label}|null, add[{label,url,icon}], links[...], logout{url,csrf}.
 * В теме панель можно вывести и вручную: {!! cms_adminbar() !!}; автоматическая вставка перед </body> тогда пропустит страницу.
 */
final class Adminbar
{
    public const MARKER = 'id="cms-adminbar"';

    public static function enabled(): bool
    {
        return (bool) config('cms.adminbar.enabled', true);
    }

    /** Вставляет панель в готовую страницу перед </body> (если её уже нет и посетитель — администратор). */
    public static function inject(string $html, ?Model $entity = null): string
    {
        if (!self::enabled() || str_contains($html, self::MARKER)) {
            return $html;
        }

        $bar = self::render($entity);

        if ($bar === '') {
            return $html;
        }

        $pos = strripos($html, '</body>');

        return $pos === false ? $html . $bar : substr($html, 0, $pos) . $bar . substr($html, $pos);
    }

    /** Готовая разметка панели или пустая строка (выключена, посетитель не администратор). */
    public static function render(?Model $entity = null): string
    {
        if (!self::enabled()) {
            return '';
        }

        $data = self::data($entity);

        if ($data === null) {
            return '';
        }

        try {
            $style = (string) view(self::part('Style', $data['theme']), ['bar' => $data]);
            $body = (string) view(self::part('Bar', $data['theme']), ['bar' => $data]);
        } catch (\Throwable $e) {
            kernel(\Neo\Network\Http\Contracts\ExceptionHandlerContract::class)->report($e);

            return '';
        }

        return $style . $body;
    }

    /** @return array<string, mixed>|null */
    public static function data(?Model $entity = null): ?array
    {
        $accessClass = '\\Modules\\Admin\\Http\\Middleware\\AdminAccess';

        if (!class_exists($accessClass)) {
            return null;
        }

        try {
            $request = request();
            $user = $request->user((config('admin.guard') ?: null));
        } catch (\Throwable) {
            return null;
        }

        if ($user === null || !$accessClass::allowed($user)) {
            return null;
        }

        $admin = '/' . trim((string) config('admin.url', 'admin'), '/');
        $theme = class_exists('\\Modules\\Admin\\Theme') ? \Modules\Admin\Theme::resolve($request) : 'light';

        $add = [];

        foreach ((array) config('admin.toolbar.add', []) as $item) {
            if (is_array($item) && isset($item['url'])) {
                $add[] = ['label' => \Modules\Admin\UI::text((string) ($item['label'] ?? $item['url'])), 'url' => (string) $item['url'], 'icon' => (string) ($item['icon'] ?? '')];
            }
        }

        $edit = null;

        if ($entity instanceof Model && isset($entity->id)) {
            $isPost = $entity instanceof \Modules\CMS\Models\Post;
            $slug = $isPost ? PostResource::$slug : PageResource::$slug;
            $edit = [
                'url' => $admin . '/' . $slug . '/' . $entity->getKey() . '/edit',
                'label' => (string) __($isPost ? 'cms::cms.adminbar.edit_post' : 'cms::cms.adminbar.edit_page'),
            ];
        }

        return [
            'theme' => $theme,
            'adminUrl' => $admin,
            'siteName' => (string) (Site::data(Locales::current(), null)['siteName'] ?? config('app.name', 'Site')),
            'user' => ['name' => (string) ($user->name ?? $user->email ?? ''), 'email' => (string) ($user->email ?? '')],
            'edit' => $edit,
            'add' => $add,
            'links' => [
                ['label' => (string) __('cms::cms.adminbar.dashboard'), 'url' => $admin . '/dashboard', 'icon' => 'fa-solid fa-gauge-high'],
            ],
            'logout' => ['url' => $admin . '/logout', 'csrf' => csrf_token()],
        ];
    }

    /** Имя view части панели по правилам подстановки. */
    public static function part(string $part, string $adminTheme): string
    {
        $root = rtrim((string) config('cms.theme.path'), '/\\');
        $site = (string) config('cms.theme.active', 'Minimalism');
        $dir = ucfirst($adminTheme);

        $candidates = [
            "{$site}/Adminbar/{$dir}/{$part}",
            "{$site}/Adminbar/{$part}",
            "Adminbar/{$dir}/{$part}",
            "Adminbar/{$part}",
        ];

        foreach ($candidates as $relative) {
            if (is_file($root . '/' . $relative . '.blade.php')) {
                return 'themes::' . str_replace('/', '.', $relative);
            }
        }

        return 'cms::Adminbar.' . $part;
    }
}
