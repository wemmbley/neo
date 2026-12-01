<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Database\Models\User;
use Neo\Presentation\Admin\Fields\Boolean;
use Neo\Presentation\Admin\Fields\DateTime;
use Neo\Presentation\Admin\Fields\ID;
use Neo\Presentation\Admin\Fields\Panel;
use Neo\Presentation\Admin\Fields\Password;
use Neo\Presentation\Admin\Fields\Select;
use Neo\Presentation\Admin\Fields\Text;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Presentation\Admin\Rule;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

/** Пользователи. Удаление мягкое (корзина), права берутся из App\Policies\UserPolicy. */
class UserResource extends Resource
{
    public static ?string $model = User::class;
    public static ?string $label = 'admin.users.label';
    public static ?string $pluralLabel = 'admin.users.plural';
    public static string $icon = 'fa-solid fa-users';
    public static ?string $group = 'admin.groups.protection';

    /** В группе «Защита» маячок о бейджах не нужен. */
    public static ?bool $badgeDot = false;

    public function badge(): int
    {
        return User::query()->count();
    }

    public function fields(ResourceRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Panel::make('admin.users.account', [
                Text::make('Email')->type('email')
                    ->rules('required', 'email', 'max:255', Rule::unique(User::class, 'email', $request->id())),

                Password::make('admin.users.password', 'password')
                    ->creationRules('required', 'min:8')
                    ->updateRules('nullable', 'min:8')
                    ->help('admin.users.password_help'),

                Boolean::make('admin.users.verified', 'email_verified_at')->timestamp()
                    ->help('admin.users.verified_help'),
            ]),

            ...$this->access($request),

            DateTime::make('admin.users.created', 'created_at')->hideFromForm(),
        ];
    }

    /**
     * Роли и точечные права пользователя. Видны и сохраняются только тем, у кого есть право user.permissions
     * (иначе любой с user.update выдал бы себе что угодно). Права из карточки добавляются к правам ролей.
     *
     * @return list<\Neo\Presentation\Admin\Fields\Field>
     */
    private function access(ResourceRequest $request): array
    {
        $viewer = $request->user();

        if ($viewer === null || !$viewer->hasPermissionTo('user.permissions')) {
            return [];
        }

        return [
            Panel::make('admin.users.access', [
                Select::make('admin.users.roles', 'roles')->relation(Role::class, 'name')->multiple()
                    ->help('admin.users.roles_help')
                    ->loadUsing(fn (User $user): array => self::ids(Role::class, $user->getRoleNames()))
                    ->saveUsing(fn (User $user, array $ids) => $user->syncRoles(...array_map('intval', $ids)))
                    ->hideFromIndex(),

                Select::make('admin.users.permissions', 'permissions')->relation(Permission::class, 'name')->dual()
                    ->help('admin.users.permissions_help')
                    ->loadUsing(fn (User $user): array => self::ids(Permission::class, $user->getDirectPermissionNames()))
                    ->saveUsing(fn (User $user, array $ids) => $user->syncPermissions(...array_map('intval', $ids)))
                    ->hideFromIndex(),
            ]),
        ];
    }

    /**
     * id записей модели (роли, права) по их названиям.
     *
     * @param class-string<\Neo\Information\Persistence\ORM\Model> $model
     * @param list<string> $names
     * @return list<string>
     */
    private static function ids(string $model, array $names): array
    {
        $ids = [];

        foreach ($model::query()->get() as $row) {
            in_array((string) $row->getAttribute('name'), $names, true) && $ids[] = (string) $row->getKey();
        }

        return $ids;
    }
}
