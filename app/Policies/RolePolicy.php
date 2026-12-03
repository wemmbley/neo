<?php

declare(strict_types=1);

namespace App\Policies;

use App\Database\Models\User;
use Neo\Security\Authorization\Policy\Policy;

/**
 * Роли. Подключается в AppServiceProvider (модель роли живёт в ядре, а не в App\Database\Models).
 * Системную роль root может менять и удалять только root.
 */
final class RolePolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('role.read');
    }

    public function view(User $user, object $role): bool
    {
        return $user->hasPermissionTo('role.read');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('role.create');
    }

    public function updateAny(User $user): bool
    {
        return $user->hasPermissionTo('role.update');
    }

    public function update(User $user, object $role): bool
    {
        return $user->hasPermissionTo('role.update') && $this->mayTouch($user, $role);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermissionTo('role.delete');
    }

    public function delete(User $user, object $role): bool
    {
        return $user->hasPermissionTo('role.delete') && $this->mayTouch($user, $role);
    }

    private function mayTouch(User $user, object $role): bool
    {
        return (string) $role->getAttribute('name') !== 'root' || $user->isSuperAdmin();
    }
}
