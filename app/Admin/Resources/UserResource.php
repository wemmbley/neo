<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Database\Models\User;
use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\DateTime;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Password;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Text;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;
use Modules\Admin\Rule;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

/** Пользователи. Удаление мягкое (корзина), права берутся из App\Policies\UserPolicy. */
class UserResource extends Resource
{
    public static ?string $model = User::class;

    /** Менял ли пользователь свой email в этом запросе (выставляет filling(), читает afterSave()). */
    private bool $ownEmailChanged = false;

    /**
     * Свой email поменялся: старые сессии и токен недействительны. Запоминаем факт, а токен и выход делает afterSave().
     */
    public function filling(\Neo\Network\Http\Request $request, ?\Neo\Information\Persistence\ORM\Model $record, array $assign): array
    {
        $viewer = $request->user(config('admin.guard'));

        $this->ownEmailChanged = $record !== null
            && $viewer !== null
            && (string) $viewer->getKey() === (string) $record->getKey()
            && isset($assign['email'])
            && strtolower((string) $assign['email']) !== strtolower((string) $record->getAttribute('email'));

        return $assign;
    }

    /**
     * После смены собственного email обновляем remember_token, закрываем сессию и отправляем на вход:
     * человек входит уже с новым адресом, а чужие выданные ему ранее токены перестают работать.
     */
    public function afterSave(\Neo\Network\Http\Request $request, \Neo\Information\Persistence\ORM\Model $model, bool $creating, string $action): mixed
    {
        if (!$this->ownEmailChanged) {
            return null;
        }

        $this->ownEmailChanged = false;

        $model->forceFill(['remember_token' => \Neo\Information\Structures\Str::random(60)])->save();

        auth(config('admin.guard'))->logout();
        $request->session()->invalidate();

        return redirect('/' . trim((string) config('admin.url', 'admin'), '/') . '/login')
            ->with('admin_flash', ['type' => 'success', 'text' => __('admin.users.email_changed')]);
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
     * @return list<\Modules\Admin\Fields\Field>
     */
    private function access(ResourceRequest $request): array
    {
        $viewer = $request->user();

        if ($viewer === null) {
            return [];
        }

        $panel = [];

        # Роли выдаёт тот, у кого есть role.assign; точечные права, только user.permissions (root).
        if ($viewer->hasPermissionTo('role.assign') || $viewer->hasPermissionTo('user.permissions')) {
            $panel[] = Select::make('admin.users.roles', 'roles')->relation(Role::class, 'name')->multiple()
                ->help('admin.users.roles_help')
                ->loadUsing(fn (User $user): array => self::ids(Role::class, $user->getRoleNames()))
                ->saveUsing(function (User $user, array $ids) use ($viewer): void {
                    $ids = array_map('intval', $ids);

                    # Без user.permissions роль root нельзя ни выдать, ни снять: иначе админ сделает root себя.
                    if (!$viewer->hasPermissionTo('user.permissions')) {
                        $root = Role::findByName('root');

                        if ($root !== null) {
                            $ids = array_values(array_diff($ids, [(int) $root->getKey()]));
                            in_array('root', $user->getRoleNames(), true) && $ids[] = (int) $root->getKey();
                        }
                    }

                    $user->syncRoles(...$ids);
                })
                ->hideFromIndex();
        }

        if ($viewer->hasPermissionTo('user.permissions')) {
            $panel[] = Select::make('admin.users.permissions', 'permissions')->relation(Permission::class, 'name')->dual()
                ->help('admin.users.permissions_help')
                ->loadUsing(fn (User $user): array => self::ids(Permission::class, $user->getDirectPermissionNames()))
                ->saveUsing(fn (User $user, array $ids) => $user->syncPermissions(...array_map('intval', $ids)))
                ->hideFromIndex();
        }

        return $panel === [] ? [] : [Panel::make('admin.users.access', $panel)];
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
