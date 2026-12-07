<?php

declare(strict_types=1);

namespace Modules\CMS\Admin;

use Modules\Admin\Explorer\Explorer;
use Modules\Admin\Menu\MenuItem;
use Modules\Admin\Menu\MenuList;
use Modules\Admin\Menu\MenuSection;
use Modules\CMS\Admin\Resources\CategoryResource;
use Modules\CMS\Admin\Resources\CommentResource;
use Modules\CMS\Admin\Resources\CommentSettingsResource;
use Modules\CMS\Admin\Resources\LocaleSettingsResource;
use Modules\CMS\Admin\Resources\MenuResource;
use Modules\CMS\Admin\Resources\ModerationResource;
use Modules\CMS\Admin\Resources\PageResource;
use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Admin\Resources\SeoSettingsResource;
use Modules\CMS\Admin\Resources\SiteSettingsResource;
use Modules\CMS\Admin\Resources\TagResource;
use Modules\CMS\Admin\Resources\ThemeSettingsResource;

/**
 * Отсеки бокового меню админки и пункты верхней панели, которые добавляет CMS. Растёт вместе с ресурсами:
 * каждая итерация дописывает сюда свои пункты (страницы, комментарии, меню и т.д.).
 */
final class CmsMenu
{
    /**
     * Меню как в WordPress: каждая группа это выпадающий список верхнего уровня. Порядок групп задаёт MenuSection::order():
     * посты 10, страницы 12, медиабиблиотека 13, классификация 14, комментарии 16, (пользователи приложения 20), внешний вид 25, система 100.
     * Список «Система» общий со всем меню (слот `system`): здесь только настройки сайта. Аналитика (27) и Мониторинг с очередями (90) идут отдельными вкладками от плагинов админки.
     *
     * @return list<MenuSection>
     */
    public static function sections(): array
    {
        # Медиабиблиотека: проводник админки (/admin/explorer/media). Пункт-ссылка сам права не проверяет, поэтому смотрим media.view здесь.
        $media = self::can('media.view') ? [
            MenuSection::make(null, fn () => [
                MenuList::make('cms::cms.media.library', fn () => [
                    MenuItem::make('cms::cms.media.library')->url(Explorer::url('media'))->icon('images'),
                ])->icon('photo-film')->badgeNotificate(false),
            ])->order(13),
        ] : [];

        return [
            ...$media,

            MenuSection::make(null, fn () => [
                MenuList::make('cms::cms.post.plural', fn () => [
                    MenuItem::make('cms::cms.post.plural', PostResource::class)->label('cms::cms.post.label')->icon('newspaper'),
                ])->icon('thumbtack')->badgeNotificate(false),
            ])->order(10),

            MenuSection::make(null, fn () => [
                MenuList::make('cms::cms.page.plural', fn () => [
                    MenuItem::make('cms::cms.page.plural', PageResource::class)->label('cms::cms.page.label')->icon('file-lines'),
                ])->icon('file')->badgeNotificate(false),
            ])->order(12),

            MenuSection::make(null, fn () => [
                MenuList::make('cms::cms.classification', fn () => [
                    MenuItem::make('cms::cms.category.plural', CategoryResource::class)->label('cms::cms.category.label')->icon('folder-tree'),
                    MenuItem::make('cms::cms.tag.plural', TagResource::class)->label('cms::cms.tag.label')->icon('tags'),
                ])->icon('sitemap')->badgeNotificate(false),
            ])->order(14),

            MenuSection::make(null, fn () => [
                MenuList::make('cms::cms.comment.plural', fn () => [
                    MenuItem::make('cms::cms.comment.plural', CommentResource::class)->label('cms::cms.comment.label')->icon('comments')->position(10),
                    MenuItem::make('cms::cms.comment.moderation', ModerationResource::class)->label('cms::cms.comment.label')->icon('shield-halved')->withBadge()->position(20),
                    MenuItem::make('cms::cms.comment.settings_item', CommentSettingsResource::class)->label('cms::cms.comment.settings_menu')
                        ->pluralLabel('cms::cms.comment.settings_menu')->icon('gear')->position(30),
                ])->icon('comment')->badgeNotificate(),
            ])->order(16),

            MenuSection::make(null, fn () => [
                MenuList::make('cms::cms.appearance', fn () => [
                    MenuItem::make('cms::cms.theme_settings.menu', ThemeSettingsResource::class)->label('cms::cms.theme_settings.menu')
                        ->pluralLabel('cms::cms.theme_settings.menu')->icon('swatchbook')->position(10),
                    MenuItem::make('cms::cms.menu.plural', MenuResource::class)->label('cms::cms.menu.label')->icon('compass')->position(20),
                ])->icon('palette')->badgeNotificate(false),
            ])->order(25),

            MenuSection::make(null, fn () => [
                MenuList::make('admin::ui.menu.system', fn () => [
                    MenuItem::make('cms::cms.system_settings', SiteSettingsResource::class)->label('cms::cms.site.menu')
                        ->pluralLabel('cms::cms.site.menu')->icon('sliders')->position(30),
                    MenuItem::make('cms::cms.locale.menu', LocaleSettingsResource::class)->label('cms::cms.locale.menu')
                        ->pluralLabel('cms::cms.locale.menu')->icon('language')->position(31),
                    MenuItem::make('cms::cms.seo_settings.menu', SeoSettingsResource::class)->label('cms::cms.seo_settings.menu')
                        ->pluralLabel('cms::cms.seo_settings.menu')->icon('magnifying-glass-chart')->position(32),
                ])->icon('gear')->slot('system')->badgeNotificate(false),
            ])->order(100),
        ];
    }

    /**
     * Пункт «Запись» для выпадающего списка «Добавить». Показывается только тем, у кого есть post.create.
     *
     * @return array{label: string, url: string, icon: string, permission: string}
     */
    public static function addPost(): array
    {
        return [
            'label' => 'cms::cms.post.label',
            'url' => '/' . trim((string) config('admin.url', 'admin'), '/') . '/posts/create',
            'icon' => 'fa-solid fa-newspaper',
            'permission' => 'post.create',
        ];
    }

    /**
     * Пункт «Страница» для выпадающего списка «Добавить». Показывается только тем, у кого есть page.create.
     *
     * @return array{label: string, url: string, icon: string, permission: string}
     */
    public static function addPage(): array
    {
        return [
            'label' => 'cms::cms.page.label',
            'url' => '/' . trim((string) config('admin.url', 'admin'), '/') . '/pages/create',
            'icon' => 'fa-solid fa-file-lines',
            'permission' => 'page.create',
        ];
    }

    /** Есть ли у текущего пользователя право (пункты-ссылки без ресурса сами права не проверяют). */
    private static function can(string $permission): bool
    {
        try {
            # Охранник из config admin.guard; пустое значение значит «охранник по умолчанию» (имя 'web' в приложении может не существовать).
            $user = request()->user((config('admin.guard') ?: null));

            return $user !== null && ($user->hasPermissionTo($permission) || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()));
        } catch (\Throwable) {
            return false;
        }
    }
}
