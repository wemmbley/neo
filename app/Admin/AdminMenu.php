<?php

declare(strict_types=1);

namespace App\Admin;

use App\Admin\Resources\PermissionResource;
use App\Admin\Resources\RoleResource;
use App\Admin\Resources\UserResource;
use Modules\Admin\AdminMenu as BaseMenu;
use Modules\Admin\Menu\MenuItem;
use Modules\Admin\Menu\MenuList;
use Modules\Admin\Menu\MenuSection;

/**
 * Меню админки. Подпись, иконки, вложенность и бейджи описываются здесь, а не в ресурсах.
 * Вёрстка меню: app/Admin/UI/Menu/Menu.blade.php (если файл есть, он заменяет встроенную).
 */
class AdminMenu extends BaseMenu
{
    public function sections(): array
    {
        return [
            # Идёт сразу после «Контента» (order 10 у CMS). Порядок отсеков: MenuSection::order().
            MenuSection::make('admin.groups.users', fn () => [
                MenuList::make('admin.groups.users', fn () => [
                    MenuItem::make('admin.users.plural', UserResource::class)->label('admin.users.label')->icon('user')->withBadge(),
                    MenuItem::make('admin.roles.plural', RoleResource::class)->label('admin.roles.label')->icon('shield-halved')->withBadge(),
                    MenuItem::make('admin.permissions.plural', PermissionResource::class)->label('admin.permissions.label')->icon('key')->withBadge(),
                ])->icon('users')->badgeNotificate(false),
            ])->order(20),
        ];
    }
}
