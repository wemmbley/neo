<?php

declare(strict_types=1);

namespace App\Policies;

use App\Database\Models\User;
use Neo\Security\Authorization\Policy\Policy;

/**
 * Права (ресурс «Права»): видеть и менять может только тот, у кого есть user.permissions, то есть root.
 * Админ управляет пользователями и ролями, но не самими правами.
 */
final class PermissionPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }

    public function view(User $user, object $permission): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }

    public function updateAny(User $user): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }

    public function update(User $user, object $permission): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }

    public function delete(User $user, object $permission): bool
    {
        return $user->hasPermissionTo('user.permissions');
    }
}
