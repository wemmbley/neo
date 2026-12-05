<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Neo\Security\Authorization\Policy\Policy;

/** Комментарии: всё через право comment.moderate (роли moderator, admin, root). Создаются только с сайта, не в админке. */
final class CommentPolicy extends Policy
{
    public function viewAny(object $user): bool
    {
        return $user->hasPermissionTo('comment.moderate');
    }

    public function view(object $user, object $comment): bool
    {
        return $user->hasPermissionTo('comment.moderate');
    }

    public function create(object $user): bool
    {
        return false;
    }

    public function updateAny(object $user): bool
    {
        return $user->hasPermissionTo('comment.moderate');
    }

    public function update(object $user, object $comment): bool
    {
        return $user->hasPermissionTo('comment.moderate');
    }

    public function deleteAny(object $user): bool
    {
        return $user->hasPermissionTo('comment.moderate');
    }

    public function delete(object $user, object $comment): bool
    {
        return $user->hasPermissionTo('comment.moderate');
    }
}
