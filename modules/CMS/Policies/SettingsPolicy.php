<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Neo\Security\Authorization\Policy\Policy;

/** Настройки сайта и комментариев: право settings.manage (admin, root). Создавать и удалять группы нельзя. */
final class SettingsPolicy extends Policy
{
    public function viewAny(object $user): bool
    {
        return $user->hasPermissionTo('settings.manage');
    }

    public function view(object $user, object $setting): bool
    {
        return $user->hasPermissionTo('settings.manage');
    }

    public function create(object $user): bool
    {
        return false;
    }

    public function updateAny(object $user): bool
    {
        return $user->hasPermissionTo('settings.manage');
    }

    public function update(object $user, object $setting): bool
    {
        return $user->hasPermissionTo('settings.manage');
    }

    public function deleteAny(object $user): bool
    {
        return false;
    }

    public function delete(object $user, object $setting): bool
    {
        return false;
    }
}
