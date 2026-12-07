<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Neo\Information\Persistence\Database\Seeding\Seeder;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

/**
 * Права и роли CMS. Идемпотентен. Запускается сидером ядра (RolesAndPermissionsSeeder) после базовых ролей.
 *
 *   marketer   диагностика посетителей (пока только право visitors.view, расширяется позже)
 *   seo        мета-теги записей и страниц; наследует marketer
 *   editor     все записи: читать, создавать, править; наследует seo и marketer
 *   moderator  пул модерируемых комментариев
 *
 * Роли admin и root получают права CMS от сидера ядра: admin через adminPermissions(), root берёт вообще все права.
 */
final class CmsRolesSeeder extends Seeder
{
    /** @var list<string> */
    public const PERMISSIONS = [
        'post.read', 'post.create', 'post.update', 'post.delete',
        'page.read', 'page.create', 'page.update', 'page.delete',
        'page.blade',   // редактор Blade страницы: исполняет PHP на сервере, поэтому только admin и root
        'seo.edit',
        'comment.moderate',
        'media.view',    // медиабиблиотека: просмотр (admin и root)
        'media.manage',  // загрузка, папки, переименование, перенос, правка, удаление: только root
        'menu.manage',   // меню сайта: admin и root
        'settings.manage',   // настройки сайта и комментариев: admin и root
        'visitors.view',
    ];

    /**
     * Роль => собственные права и роли, чьи права она наследует.
     * admin.access нужен каждой роли: без него в админку не войти.
     *
     * @var array<string, array{inherits: list<string>, own: list<string>}>
     */
    private const ROLES = [
        'marketer' => ['inherits' => [], 'own' => ['admin.access', 'visitors.view']],
        'seo' => ['inherits' => ['marketer'], 'own' => ['post.read', 'page.read', 'seo.edit']],
        'editor' => ['inherits' => ['seo', 'marketer'], 'own' => ['post.read', 'post.create', 'post.update']],
        'moderator' => ['inherits' => [], 'own' => ['admin.access', 'comment.moderate']],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name);
        }

        foreach (self::ROLES as $name => $_) {
            Role::findOrCreate($name)->givePermissionTo(...$this->permissionsOf($name));
        }
    }

    /** Права CMS для роли admin (все, кроме media.manage). Вызывается сидером ядра. @return list<string> */
    public function adminPermissions(): array
    {
        # Всё, кроме управления медиабиблиотекой: admin только смотрит её, править и удалять файлы может root.
        return array_values(array_diff(self::PERMISSIONS, ['media.manage']));
    }

    /**
     * Права роли вместе с унаследованными.
     *
     * @return list<string>
     */
    private function permissionsOf(string $role): array
    {
        $permissions = self::ROLES[$role]['own'];

        foreach (self::ROLES[$role]['inherits'] as $parent) {
            $permissions = [...$permissions, ...$this->permissionsOf($parent)];
        }

        return array_values(array_unique($permissions));
    }
}
