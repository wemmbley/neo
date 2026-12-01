<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use Closure;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;
use Neo\Presentation\Admin\Fields\ID;
use Neo\Presentation\Admin\Fields\Select;
use Neo\Presentation\Admin\Fields\Text;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Permission\PermissionRegistrar;

/**
 * Права, сгруппированные по точке: `user.read`, `user.create`, `user.update` и `user.delete` в списке одна строка «user».
 * Открывая группу, можно управлять её действиями (read, create ...): добавлять, переименовывать, удалять.
 * В базе это по-прежнему отдельные права «группа.действие»; ссылки строки группы ведут на её наименьшую запись.
 */
class PermissionResource extends Resource
{
    public static ?string $model = Permission::class;

    public static ?string $label = 'admin.permissions.label';
    public static ?string $pluralLabel = 'admin.permissions.plural';

    public static string $icon = 'fa-solid fa-key';
    public static ?string $group = 'admin.groups.protection';

    public static int $order = 30;

    public static bool $softDeletes = false;

    /** В группе «Защита» маячок о бейджах не нужен. */
    public static ?bool $badgeDot = false;

    private const SEPARATOR = '.';
    private const SUGGESTIONS = ['read', 'create', 'update', 'delete'];

    public static function collapseBy(): ?array
    {
        return ['column' => 'name', 'separator' => self::SEPARATOR];
    }

    /** Бейдж: сколько групп прав. */
    public function badge(): int
    {
        $groups = [];

        foreach (Permission::query()->get() as $permission) {
            $groups[self::split((string) $permission->getAttribute('name'))[0]] = true;
        }

        return count($groups);
    }

    public function fields(ResourceRequest $request): array
    {
        $own = $request->record() === null ? null : self::split((string) $request->record()->getAttribute('name'))[0];

        # Список: колонка «Группа» (ядро сворачивает имена по точке) и колонка «Действия». Вторая берёт колонку guard_name
        # только как носитель: её значение подменяется перечнем действий строки группы. В формах обе скрыты.
        $group = Text::make('admin.permissions.group', 'name')->sortable()->hideFromForm()->hideFromDetail();

        $actions = Text::make('admin.permissions.actions', 'guard_name')->hideFromForm()->hideFromDetail()
            ->displayUsing(static fn (mixed $value, array $row): string => implode(', ', $row['_items'] ?? []));
        $actions->sortable = $actions->filterable = $actions->searchable = false;

        return [
            ID::make()->sortable(),
            $group,
            $actions,

            Text::make('admin.permissions.group', 'group')
                ->help('admin.permissions.group_help')
                ->rules('required', 'max:100', static function (string $attribute, mixed $value, Closure $fail) use ($own): void {
                    $name = trim((string) $value);

                    if ($name === '') {
                        return;
                    }

                    if (!preg_match('/^[a-z0-9_*-]+$/i', $name)) {
                        $fail((string) __('admin.permissions.bad_action'));
                    } elseif ($name !== $own && self::members($name) !== []) {
                        $fail((string) __('admin.permissions.taken'));
                    }
                })
                ->loadUsing(static fn (Permission $permission): string => self::split((string) $permission->getAttribute('name'))[0])
                ->saveUsing(static fn () => null)
                ->hideFromIndex(),

            Select::make('admin.permissions.actions', 'actions')->tags(self::SUGGESTIONS)
                ->help('admin.permissions.actions_help')
                ->rules(static function (string $attribute, mixed $value, Closure $fail): void {
                    $list = array_values(array_filter((array) $value, static fn (mixed $v): bool => (string) $v !== ''));

                    if ($list === []) {
                        $fail((string) __('admin.permissions.need_action'));

                        return;
                    }

                    foreach ($list as $action) {
                        if (!preg_match('/^[a-z0-9_*-]+$/i', (string) $action)) {
                            $fail((string) __('admin.permissions.bad_action'));

                            return;
                        }
                    }
                })
                ->loadUsing(static fn (Permission $permission): array => array_keys(self::tails(self::split((string) $permission->getAttribute('name'))[0])))
                ->saveUsing(static fn (Permission $permission, array $actions, Request $request) => self::sync($permission, $request, $actions))
                ->hideFromIndex(),
        ];
    }

    /** Новая группа: сама запись создаётся как «группа.первое_действие», остальные действия добавит saveUsing. */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        if ($record !== null) {
            return $assign;
        }

        $first = array_values(array_filter((array) $request->input('actions'), static fn (mixed $v): bool => (string) $v !== ''))[0] ?? '';

        return [...$assign, 'name' => trim((string) $request->input('group')) . self::SEPARATOR . $first];
    }

    /** Удаление строки списка стирает всю группу: и права, и их привязки к ролям и пользователям. */
    public function deleting(Model $record): void
    {
        $group = self::split((string) $record->getAttribute('name'))[0];

        foreach (self::members($group) as $permission) {
            $permission->getKey() === $record->getKey() || self::drop($permission);
        }

        self::unlink($record);
    }

    # ---------------------------------------------------------------- действия группы

    /**
     * Приводит права группы к списку $actions. Переименование группы переименовывает все её права (привязки сохраняются).
     * Запись, по которой открыта форма, не удаляется: если её действие убрали, она становится первым новым действием.
     *
     * @param list<string> $actions
     */
    private static function sync(Permission $record, Request $request, array $actions): void
    {
        $old = self::split((string) $record->getAttribute('name'))[0];
        $new = trim((string) $request->input('group')) ?: $old;
        $want = array_values(array_unique(array_filter(array_map('strval', $actions), static fn (string $a): bool => $a !== '')));

        if ($new !== $old) {
            foreach (self::members($old) as $name => $permission) {
                $permission->forceFill(['name' => $new . substr($name, strlen($old))])->save();
            }
        }

        $have = self::tails($new);
        $added = array_values(array_diff($want, array_keys($have)));
        $removed = array_diff(array_keys($have), $want);

        foreach ($have as $tail => $permission) {
            if ($permission->getKey() === $record->getKey() && in_array($tail, $removed, true) && $added !== []) {
                $permission->forceFill(['name' => $new . self::SEPARATOR . array_shift($added)])->save();
                $removed = array_diff($removed, [$tail]);
            }
        }

        foreach ($removed as $tail) {
            self::drop($have[$tail]);
        }

        foreach ($added as $tail) {
            Permission::create(['name' => $new . self::SEPARATOR . $tail, 'guard_name' => (string) ($record->getAttribute('guard_name') ?: 'web')]);
        }

        PermissionRegistrar::forgetCachedPermissions();

        # Запись формы могла быть переименована или стёрта вместе с убранным действием: подстраиваем её под уцелевшую
        # строку группы, на неё поведёт редирект после сохранения.
        $left = array_values(self::members($new));

        foreach ($left as $permission) {
            if ($permission->getKey() === $record->getKey()) {
                $record->forceFill(['name' => $permission->getAttribute('name')]);

                return;
            }
        }

        $left !== [] && $record->forceFill(['id' => $left[0]->getKey(), 'name' => $left[0]->getAttribute('name')]);
    }

    /**
     * Права группы: «название целиком» => модель.
     *
     * @return array<string, Permission>
     */
    private static function members(string $group): array
    {
        $out = [];

        foreach (Permission::query()->get() as $permission) {
            $name = (string) $permission->getAttribute('name');
            str_starts_with($name, $group . self::SEPARATOR) && $out[$name] = $permission;
        }

        return $out;
    }

    /**
     * Права группы: «действие» => модель.
     *
     * @return array<string, Permission>
     */
    private static function tails(string $group): array
    {
        $out = [];

        foreach (self::members($group) as $name => $permission) {
            $out[substr($name, strlen($group) + 1)] = $permission;
        }

        return $out;
    }

    /** @return array{0: string, 1: string} группа и действие: «user.read» -> [user, read] */
    private static function split(string $name): array
    {
        $at = strpos($name, self::SEPARATOR);

        return $at === false ? [$name, ''] : [substr($name, 0, $at), substr($name, $at + 1)];
    }

    private static function drop(Permission $permission): void
    {
        self::unlink($permission);
        $permission->delete();
    }

    /** Убирает права из ролей и пользователей (в таблицах нет внешних ключей, каскада не будет). */
    private static function unlink(Permission $permission): void
    {
        $db = $permission->getConnection();

        foreach (['role_permissions', 'user_permissions'] as $table) {
            $db->table(PermissionRegistrar::table($table))->where('permission_id', '=', $permission->getKey())->delete();
        }
    }
}
