<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Neo\Security\Authorization\Policy\Policy;

/**
 * Категории и метки. Отдельных прав таксономий пока нет: смотреть может тот, кто читает записи, менять тот,
 * кто их правит (post.update), удалять тот, кто удаляет (post.delete). Отдельные права появятся с итерацией «Локализация/SEO».
 */
final class TermPolicy extends Policy
{
    public function viewAny(object $user): bool
    {
        return $user->hasPermissionTo('post.read') || $user->hasPermissionTo('post.update');
    }

    public function view(object $user, object $term): bool
    {
        return $this->viewAny($user);
    }

    public function create(object $user): bool
    {
        return $user->hasPermissionTo('post.update');
    }

    public function updateAny(object $user): bool
    {
        return $user->hasPermissionTo('post.update');
    }

    public function update(object $user, object $term): bool
    {
        return $user->hasPermissionTo('post.update');
    }

    public function deleteAny(object $user): bool
    {
        return $user->hasPermissionTo('post.delete');
    }

    public function delete(object $user, object $term): bool
    {
        return $user->hasPermissionTo('post.delete');
    }
}
