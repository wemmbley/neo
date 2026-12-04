<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Neo\Security\Authorization\Policy\Policy;

/**
 * Записи. Видеть и открывать форму: post.read, post.update или seo.edit (роль «seo» правит только мета-теги:
 * её форма состоит из одной вкладки SEO). Создавать: post.create; править: post.update или seo.edit; удалять: post.delete.
 */
final class PostPolicy extends Policy
{
    public function viewAny(object $user): bool
    {
        return $this->any($user, 'post.read', 'post.update', 'seo.edit');
    }

    public function view(object $user, object $post): bool
    {
        return $this->any($user, 'post.read', 'post.update', 'seo.edit');
    }

    public function create(object $user): bool
    {
        return $user->hasPermissionTo('post.create');
    }

    public function updateAny(object $user): bool
    {
        return $this->any($user, 'post.update', 'seo.edit');
    }

    public function update(object $user, object $post): bool
    {
        return $this->any($user, 'post.update', 'seo.edit');
    }

    public function deleteAny(object $user): bool
    {
        return $user->hasPermissionTo('post.delete');
    }

    public function delete(object $user, object $post): bool
    {
        return $user->hasPermissionTo('post.delete');
    }

    private function any(object $user, string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($user->hasPermissionTo($permission)) {
                return true;
            }
        }

        return false;
    }
}
