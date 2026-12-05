<?php

declare(strict_types=1);

namespace Modules\CMS\Admin;

use Modules\Admin\Menu\MenuItem;
use Modules\Admin\Menu\MenuSection;
use Modules\CMS\Admin\Resources\CategoryResource;
use Modules\CMS\Admin\Resources\CommentResource;
use Modules\CMS\Admin\Resources\CommentSettingsResource;
use Modules\CMS\Admin\Resources\MenuResource;
use Modules\CMS\Admin\Resources\ModerationResource;
use Modules\CMS\Admin\Resources\PageResource;
use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Admin\Resources\SiteSettingsResource;
use Modules\CMS\Admin\Resources\TagResource;

/**
 * Отсеки бокового меню админки и пункты верхней панели, которые добавляет CMS. Растёт вместе с ресурсами:
 * каждая итерация дописывает сюда свои пункты (страницы, комментарии, меню и т.д.).
 */
final class CmsMenu
{
    /** @return list<MenuSection> */
    public static function sections(): array
    {
        return [
            MenuSection::make('cms::cms.group', [
                MenuItem::make('cms::cms.post.plural', PostResource::class)->label('cms::cms.post.label')->icon('newspaper'),
                MenuItem::make('cms::cms.page.plural', PageResource::class)->label('cms::cms.page.label')->icon('file-lines'),
                MenuItem::make('cms::cms.category.plural', CategoryResource::class)->label('cms::cms.category.label')->icon('folder-tree'),
                MenuItem::make('cms::cms.tag.plural', TagResource::class)->label('cms::cms.tag.label')->icon('tags'),
                MenuItem::make('cms::cms.menu.plural', MenuResource::class)->label('cms::cms.menu.label')->icon('bars'),
                MenuItem::make('cms::cms.comment.plural', CommentResource::class)->label('cms::cms.comment.label')->icon('comments'),
                MenuItem::make('cms::cms.comment.moderation', ModerationResource::class)->label('cms::cms.comment.label')->icon('shield-halved')->withBadge(),
            ]),
            MenuSection::make('cms::cms.settings_group', [
                MenuItem::make('cms::cms.site.menu', SiteSettingsResource::class)->label('cms::cms.site.menu')->icon('sliders'),
                MenuItem::make('cms::cms.comment.settings_menu', CommentSettingsResource::class)->label('cms::cms.comment.settings_menu')->icon('gear'),
            ]),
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
}
