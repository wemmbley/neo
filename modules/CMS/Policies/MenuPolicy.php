<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Neo\Security\Authorization\Policy\Policy;

/** Меню сайта: право menu.manage (admin, root). */
final class MenuPolicy extends Policy
{
    public function viewAny(object $user): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }

    public function view(object $user, object $menu): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }

    public function create(object $user): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }

    public function updateAny(object $user): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }

    public function update(object $user, object $menu): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }

    public function deleteAny(object $user): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }

    public function delete(object $user, object $menu): bool
    {
        return $user->hasPermissionTo('menu.manage');
    }
}
