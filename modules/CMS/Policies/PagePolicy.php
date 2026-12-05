<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Neo\Security\Authorization\Policy\Policy;

/**
 * Страницы. Видеть и открывать форму: page.read, page.update или seo.edit (роль «seo» правит только мета-теги).
 * Создавать: page.create; править: page.update или seo.edit; удалять: page.delete.
 * Редактор Blade (вкладка «Прототип») отдельное право page.blade, у admin и root.
 */
final class PagePolicy extends Policy
{
    public function viewAny(object $user): bool
    {
        return $this->any($user, 'page.read', 'page.update', 'seo.edit');
    }

    public function view(object $user, object $page): bool
    {
        return $this->any($user, 'page.read', 'page.update', 'seo.edit');
    }

    public function create(object $user): bool
    {
        return $user->hasPermissionTo('page.create');
    }

    public function updateAny(object $user): bool
    {
        return $this->any($user, 'page.update', 'seo.edit');
    }

    public function update(object $user, object $page): bool
    {
        return $this->any($user, 'page.update', 'seo.edit');
    }

    public function deleteAny(object $user): bool
    {
        return $user->hasPermissionTo('page.delete');
    }

    public function delete(object $user, object $page): bool
    {
        return $user->hasPermissionTo('page.delete');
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
