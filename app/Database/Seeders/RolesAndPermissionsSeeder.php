<?php

declare(strict_types=1);

namespace App\Database\Seeders;

use Neo\Information\Persistence\Database\Seeding\Seeder;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

/**
 * Базовые роли и права. Идемпотентен.
 *
 *   admin   всё про пользователей, включая выдачу ролей и прав (user.permissions)
 *   devops  вход в админку и мониторинг сайта; конкретному пользователю права добавляются в его карточке
 *   user    без прав
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['user.read', 'user.create', 'user.update', 'user.delete', 'user.permissions', 'admin.access', 'monitoring.view'] as $name) {
            Permission::findOrCreate($name);
        }

        Role::findOrCreate('user');
        Role::findOrCreate('admin')
            ->givePermissionTo(
                'user.read', 'user.create', 'user.update', 'user.delete', 'user.permissions'
            );

        Role::findOrCreate('devops')
            ->givePermissionTo('admin.access', 'monitoring.view');
    }
}
