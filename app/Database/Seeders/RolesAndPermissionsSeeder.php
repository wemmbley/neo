<?php

declare(strict_types=1);

namespace App\Database\Seeders;

use Neo\Information\Persistence\Database\Seeding\Seeder;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

/**
 * Базовые роли и права. Идемпотентен.
 *
 *   user    без прав
 *   admin   пользователи и роли (включая выдачу ролей), но без выдачи прямых прав (user.permissions)
 *   devops  вход в админку и мониторинг сайта
 *   root    всё без исключений, включая права модулей; единственный, кто правит права
 *
 * Модули (CMS и др.) добавляют свои сидеры в `database.module_seeders` (Seeder + необязательный adminPermissions()):
 * они создают свои права и роли после ядра. Затем admin получает права модулей, а root, вообще все права. Выключили модуль: сидер ядра работает как прежде.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** @var list<string> */
    private const CORE = [
        'user.read', 'user.create', 'user.update', 'user.delete',
        'role.read', 'role.create', 'role.update', 'role.delete', 'role.assign',
        'monitoring.view', 'monitoring.manage',
        'user.permissions',
        'admin.access',
        'monitoring.view',
    ];

    public function run(): void
    {
        foreach (self::CORE as $name) {
            Permission::findOrCreate($name);
        }

        Role::findOrCreate('user');

        $admin = Role::findOrCreate('admin');
        $admin->givePermissionTo(
            'user.read', 'user.create', 'user.update', 'user.delete',
            'role.read', 'role.create', 'role.update', 'role.delete', 'role.assign',
            'admin.access', 'monitoring.view', 'monitoring.manage'
        );

        Role::findOrCreate('devops')->givePermissionTo('admin.access', 'monitoring.view');

        $root = Role::findOrCreate('root');

        # Сидеры модулей создают свои права и роли. Если у сидера есть метод adminPermissions(), эти права получает admin.
        foreach ((array) config('database.module_seeders', []) as $class) {
            if (!is_string($class) || !class_exists($class) || !is_subclass_of($class, Seeder::class)) {
                continue;
            }

            $seeder = kernel($class);
            $seeder->run();

            $granted = method_exists($seeder, 'adminPermissions') ? $seeder->adminPermissions() : [];

            if ($granted !== []) {
                $admin->givePermissionTo(...array_values(array_map('strval', $granted)));
            }
        }

        $all = [];

        foreach (Permission::query()->get() as $permission) {
            $all[] = (string) $permission->getAttribute('name');
        }

        $all !== [] && $root->givePermissionTo(...$all);
    }
}
