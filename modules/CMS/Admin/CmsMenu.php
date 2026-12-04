<?php

declare(strict_types=1);

namespace Modules\CMS\Admin;

use Modules\Admin\Menu\MenuItem;
use Modules\Admin\Menu\MenuSection;
use Modules\CMS\Admin\Resources\CategoryResource;
use Modules\CMS\Admin\Resources\PostResource;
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
                MenuItem::make('cms::cms.category.plural', CategoryResource::class)->label('cms::cms.category.label')->icon('folder-tree'),
                MenuItem::make('cms::cms.tag.plural', TagResource::class)->label('cms::cms.tag.label')->icon('tags'),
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
}
