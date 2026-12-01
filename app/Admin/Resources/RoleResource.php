<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use Neo\Presentation\Admin\Fields\ID;
use Neo\Presentation\Admin\Fields\Select;
use Neo\Presentation\Admin\Fields\Text;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

/** Роли. Права роли выбираются двойным списком: слева все права, справа права этой роли. Guard всегда «web». */
class RoleResource extends Resource
{
    public static ?string $model = Role::class;

    public static ?string $label = 'admin.roles.label';
    public static ?string $pluralLabel = 'admin.roles.plural';

    public static string $icon = 'fa-solid fa-shield-halved';
    public static ?string $group = 'admin.groups.protection';

    public static int $order = 20;

    public static bool $softDeletes = false;

    /** В группе «Защита» маячок о бейджах не нужен. */
    public static ?bool $badgeDot = false;

    public function badge(): int
    {
        return Role::query()->count();
    }

    public function fields(ResourceRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('admin.roles.name', 'name')
                ->rules('required', 'string', 'max:255'),

            Select::make('admin.roles.permissions', 'permissions')->relation(Permission::class, 'name')->dual()
                ->help('admin.roles.permissions_help')
                ->loadUsing(static fn (Role $role): array => self::ids($role->permissionNames()))
                ->saveUsing(static fn (Role $role, array $ids) => $role->syncPermissions(...array_map('intval', $ids)))
                ->hideFromIndex(),
        ];
    }

    /**
     * id прав по их названиям.
     *
     * @param list<string> $names
     * @return list<string>
     */
    private static function ids(array $names): array
    {
        $ids = [];

        foreach (Permission::query()->get() as $permission) {
            in_array((string) $permission->getAttribute('name'), $names, true) && $ids[] = (string) $permission->getKey();
        }

        return $ids;
    }
}
