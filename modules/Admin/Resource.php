<?php

declare(strict_types=1);

namespace Modules\Admin;

use LogicException;
use Neo\Information\Persistence\ORM\Builder;
use Neo\Information\Persistence\ORM\Metadata\ModelMetadata;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Structures\Str;
use Neo\Information\Persistence\ORM\Attributes\Relations\BelongsTo;
use Neo\Information\Persistence\ORM\Attributes\Relations\HasOne;
use Neo\Network\ResourceAPI\ResourceAPI;
use Neo\Network\ResourceAPI\ResourceRegistry;
use Modules\Admin\Fields\Field;
use Modules\Admin\Fields\Group;
use ReflectionClass;

/**
 * Ресурс админки: описание таблицы, формы и страницы просмотра одной модели.
 *
 *     class PostResource extends Resource
 *     {
 *         public static ?string $model = Post::class;
 *
 *         public function fields(ResourceRequest $request): array
 *         {
 *             return [ID::make(), Text::make('Title')->rules(['required', 'string', 'max:255'])];
 *         }
 *     }
 *
 * Список полей это и колонки таблицы, и форма, и белый список записи: чего нет в fields() — того админка не пишет.
 */
abstract class Resource
{
    public static ?string $model = null;
    public static ?string $slug = null;

    /** Порядок ресурса при автоматической сортировке реестра. Структура меню (отсеки, списки, иконки, названия) задаётся в AdminMenu. */
    public static int $order = 100;

    /** Классы цвета бейджа в меню (фон и текст), напр. 'bg-red-100 text-red-700'. null — admin.menu.badge_class. */
    public static ?string $badgeClass = null;

    /** Мягкое удаление (если модель с #[SoftDeletes]); false — всегда удалять навсегда. */
    public static bool $softDeletes = true;

    /**
     * Ресурс без списка: вместо таблицы сразу открывается форма единственной записи (настройки сайта и т.п.).
     * Запись отдаёт singleRecord() (создаёт её при первом обращении). «Назад» ведёт на дашборд, а не в список.
     */
    public static bool $single = false;

    /** true: «просмотр» записи в таблице открывает её страницу на сайте в новой вкладке (siteUrl()), а не карточку админки. */
    public static bool $openOnSite = false;

    public static ?int $perPage = null;

    /** @return list<Field|Group> */
    abstract public function fields(ResourceRequest $request): array;

    /** Панель над таблицей: `Node::make(...)` / `Widget::make()` внутри метода или возврат из него. */
    public function toolbar(): mixed
    {
        return null;
    }

    /**
     * Свёртка строк списка: `['column' => 'name', 'separator' => '.']` собирает `user.read`, `user.create` в одну строку `user`.
     * В строке группы лежат `_items` (хвосты: read, create) и `_count`; ключом строки (id) служит наименьший id группы,
     * поэтому её ссылки «открыть/изменить/удалить» работают с настоящей записью. null — без свёртки.
     *
     * @return array{column: string, separator?: string}|null
     */
    public static function collapseBy(): ?array
    {
        return null;
    }

    /** Перед удалением записи (в том числе из массового действия): тут можно убрать связанные записи группы. */
    public function deleting(Model $record): void {}

    /**
     * Перед записью модели: можно дополнить значения колонок (например, имя новой записи, собранное из нескольких полей).
     * $record — null при создании.
     *
     * @param array<string, mixed> $assign
     * @return array<string, mixed>
     */
    public function filling(\Neo\Network\Http\Request $request, ?Model $record, array $assign): array
    {
        return $assign;
    }

    /**
     * Бейдж рядом с пунктом меню (показывается, если у пункта вызван ->withBadge()).
     * По умолчанию — число записей модели ресурса (модель берётся из $model или из имени класса: RoleResource => Role).
     * Переопределите, чтобы считать по-своему: число или текст; null / false / '' — бейджа нет (0 покажется, верните null, чтобы скрыть).
     * Можно вернуть и ['text' => 5, 'class' => 'bg-red-100 text-red-700'] — цвет под состояние.
     *
     *     public function badge(): int { return User::query()->where('active', true)->count(); }
     */
    public function badge(): string|int|float|array|false|null
    {
        return static::query()->count();
    }

    /**
     * Правая колонка формы создания/редактирования (готовый HTML: сайдбар с мета-данными, SEO-оценкой и т.п.).
     * null — сайдбара нет, форма занимает обычную ширину. $mode: 'create' | 'edit'.
     */
    public function sidebar(?Model $record, string $mode): ?string
    {
        return null;
    }

    /** Единственная запись ресурса с $single = true (создаётся при первом обращении). */
    public function singleRecord(): ?Model
    {
        return null;
    }

    /**
     * Кнопки formActions() рисуются не в шапке формы, а внутри самой формы (например, полем-кнопками в панели Aside).
     * Тогда в шапке остаётся только «Назад».
     */
    public function actionsInSidebar(): bool
    {
        return false;
    }

    /**
     * Номера вкладок первого переключателя формы, на которых сайдбар скрыт, а форма занимает всю ширину
     * (например, вкладка предпросмотра страницы). Нумерация с нуля, как в порядке Tab::make().
     *
     * @return list<int>
     */
    public function sidebarHiddenOnTabs(): array
    {
        return [];
    }

    /**
     * Кнопки отправки формы вместо единственной «Сохранить». Каждая: ['label' => текст или ключ перевода,
     * 'value' => что придёт в $action метода afterSave(), 'class' => доп. классы, 'primary' => bool].
     * Пустой список — одна кнопка «Сохранить».
     *
     * @return list<array{label: string, value: string, class?: string, primary?: bool}>
     */
    public function formActions(?Model $record, string $mode): array
    {
        return [];
    }

    /**
     * Сразу после записи модели и её связей. $action — value нажатой кнопки из formActions() ('' у кнопки по умолчанию).
     * Верните Response (redirect(...)), чтобы заменить переход после сохранения; null — стандартный редирект на просмотр записи.
     */
    public function afterSave(\Neo\Network\Http\Request $request, Model $model, bool $creating, string $action): mixed
    {
        return null;
    }

    /** @return list<Action> */
    public function actions(): array
    {
        return [];
    }

    /** Заголовок записи в хлебных крошках и подтверждении удаления. */
    public function title(Model $record): string
    {
        foreach ($this->leaves(new ResourceRequest(request(), $record, 'show')) as $field) {
            if ($field->type === 'text' && $field->onIndex && !$field->isSecret()) {
                $value = $this->values($record)[$field->name] ?? null;

                if (is_scalar($value) && $value !== '') {
                    return (string) $value;
                }
            }
        }

        return static::label() . ' #' . $record->getKey();
    }

    # ---------------------------------------------------------------- метаданные

    /** @return class-string<Model> */
    public static function modelClass(): string
    {
        if (is_string(static::$model) && static::$model !== '') {
            return static::$model;
        }

        $base = (string) preg_replace('/Resource$/', '', (new ReflectionClass(static::class))->getShortName());

        foreach ((array) config('admin.models_namespaces', []) as $namespace) {
            $class = rtrim((string) $namespace, '\\') . '\\' . $base;

            if (class_exists($class)) {
                return $class;
            }
        }

        throw new LogicException(static::class . ': не удалось определить модель, задайте public static ?string $model.');
    }

    public static function slug(): string
    {
        return static::$slug ?? str_replace('_', '-', Str::snake(Str::plural(Str::basename(static::modelClass()))));
    }

    public static function label(): string
    {
        $meta = AdminMenu::meta(static::class);

        return UI::text($meta['label'] ?? Str::basename(static::modelClass()));
    }

    public static function pluralLabel(): string
    {
        $meta = AdminMenu::meta(static::class);

        return UI::text($meta['plural'] ?? Str::plural(Str::basename(static::modelClass())));
    }

    public static function perPage(): int
    {
        return max(1, min(50, static::$perPage ?? (int) config('admin.per_page', 15)));
    }

    public static function metadata(): ModelMetadata
    {
        return ModelMetadata::for(static::modelClass());
    }

    public static function primaryColumn(): string
    {
        return static::metadata()->primaryColumn;
    }

    /** Колонка мягкого удаления или null, если ресурс удаляет навсегда. */
    public static function softColumn(): ?string
    {
        return static::$softDeletes ? static::metadata()->softDeleteColumn : null;
    }

    public static function query(bool $trashed = false): Builder
    {
        $query = static::modelClass()::query();

        if (static::metadata()->softDeleteColumn !== null) {
            $trashed ? $query->onlyTrashed() : $query->withoutTrashed();
        }

        return $query;
    }

    public static function find(string $id, bool $withTrashed = true): ?Model
    {
        $query = static::modelClass()::query();

        if ($withTrashed && static::metadata()->softDeleteColumn !== null) {
            $query->withTrashed();
        }

        return $query->whereKey($id)->first();
    }

    /** Стереть навсегда записи, пролежавшие в корзине дольше $days дней. @return int сколько стёрто */
    public static function purge(int $days): int
    {
        $column = static::softColumn();

        if ($column === null) {
            return 0;
        }

        $cutoff = date('Y-m-d H:i:s', strtotime('-' . max(0, $days) . ' days'));
        $count = 0;

        foreach (static::query(true)->where($column, '<', $cutoff)->limit(500)->get() as $model) {
            $model->forceDelete() && $count++;
        }

        return $count;
    }

    /** Стереть из корзины всё. */
    public static function flush(): int
    {
        return static::softColumn() === null ? 0 : static::purge(-1000000);
    }

    # ---------------------------------------------------------------- поля

    /**
     * Плоский список полей (без Panel/Tab) в порядке объявления.
     *
     * @return list<Field>
     */
    public function leaves(ResourceRequest $request): array
    {
        $out = [];
        $walk = static function (array $items) use (&$walk, &$out): void {
            foreach ($items as $item) {
                if ($item instanceof Group) {
                    $walk($item->children());
                } elseif ($item instanceof Field) {
                    $out[] = $item;
                }
            }
        };
        $walk($this->fields($request));

        foreach ($out as $field) {
            $field->modelClass = static::modelClass();
        }

        # Fail fast: поле со связью, которой нет в модели, ломает страницу сразу, а не тихо пустой колонкой.
        foreach ($out as $field) {
            if (str_contains($field->name, '.')) {
                static::resolvePath($field->name);
            }
        }

        return $out;
    }

    /**
     * Значения записи по именам колонок (скрытые #[Hidden] и пароли не попадают).
     *
     * @return array<string, mixed>
     */
    /** Адрес записи на сайте для «просмотра» при $openOnSite; null: открыть обычную карточку админки. */
    public function siteUrl(Model $record): ?string
    {
        return null;
    }

    public function values(Model $record): array
    {
        $meta = static::metadata();
        $values = [];

        foreach ($record->toArray() as $key => $value) {
            $values[isset($meta->fields[$key]) ? $meta->fields[$key]->column : $key] = $value;
        }

        return $values;
    }

    /**
     * Путь вида «order.status» -> связи, модель и колонка. Бросает LogicException сразу, если связи нет,
     * она не «к одному» или в связанной модели нет такой колонки.
     *
     * @return array{relations: list<string>, models: list<class-string>, column: string}
     */
    public static function resolvePath(string $path): array
    {
        $segments = explode('.', $path);
        $column = (string) array_pop($segments);
        $class = static::modelClass();
        $relations = $models = [];

        foreach ($segments as $name) {
            $definition = ModelMetadata::for($class)->relations[$name] ?? null;

            if ($definition === null) {
                throw new LogicException(sprintf(
                    '%s: поле «%s» ссылается на связь «%s», но в модели %s такая связь не объявлена (атрибут #[BelongsTo], #[HasOne] ...). Объявлены: %s.',
                    static::class, $path, $name, $class, implode(', ', array_keys(ModelMetadata::for($class)->relations)) ?: 'нет',
                ));
            }

            if (!($definition instanceof BelongsTo || $definition instanceof HasOne)) {
                throw new LogicException(sprintf(
                    '%s: поле «%s»: связь «%s» модели %s не «к одному». В колонках таблицы поддерживаются только BelongsTo и HasOne.',
                    static::class, $path, $name, $class,
                ));
            }

            if ($definition->related === null || !class_exists($definition->related)) {
                throw new LogicException(sprintf('%s: поле «%s»: у связи «%s» не найден класс связанной модели.', static::class, $path, $name));
            }

            $relations[] = $name;
            $class = $definition->related;
            $models[] = $class;
        }

        $meta = ModelMetadata::for($class);

        if (!isset($meta->columns[$column]) || $meta->fieldByColumn($column)?->hidden) {
            throw new LogicException(sprintf('%s: поле «%s»: в модели %s нет доступной колонки «%s».', static::class, $path, $class, $column));
        }

        return ['relations' => $relations, 'models' => $models, 'column' => $column];
    }

    /**
     * Что нужно ядру ResourceAPI, чтобы разобрать фильтры, сортировку и поиск списка: дескриптор ресурса,
     * закрытый реестр со связанными моделями и строка include. Ничего из этого нигде не регистрируется
     * для API (адресов и маршрутов у него нет), поэтому публичный API и обработка его ошибок не затронуты.
     *
     * @param list<Field> $fields
     * @return array{resource: ResourceAPI, registry: ResourceRegistry, include: string}
     */
    public static function plan(array $fields): array
    {
        $pk = static::primaryColumn();
        $main = ['columns' => [$pk], 'filter' => [$pk], 'sort' => [$pk], 'search' => [], 'include' => []];
        $related = [];
        $include = [];

        foreach ($fields as $field) {
            if (!$field->onIndex || $field->isSecret() || $field->virtual) {
                continue;
            }

            if (!str_contains($field->name, '.')) {
                $main['columns'][] = $field->name;
                $field->filterable && $main['filter'][] = $field->name;
                $field->sortable && $main['sort'][] = $field->name;
                $field->searchable && $field->type === 'text' && $main['search'][] = $field->name;
                continue;
            }

            $path = static::resolvePath($field->name);
            $include[implode('.', $path['relations'])] = true;

            # Каждая связь на пути отдаёт своей модели колонку-мост к следующей: достаточно include.
            foreach ($path['relations'] as $i => $relation) {
                $owner = $i === 0 ? null : $path['models'][$i - 1];
                $owner === null ? $main['include'][] = $relation : $related[$owner]['include'][] = $relation;
            }

            $last = $path['models'][count($path['models']) - 1];
            $related[$last]['columns'][] = $path['column'];
            $field->filterable && $related[$last]['filter'][] = $path['column'];
            $field->sortable && $related[$last]['sort'][] = $path['column'];
        }

        if (($soft = static::metadata()->softDeleteColumn) !== null) {
            $main['columns'][] = $soft;
            $main['filter'][] = $main['sort'][] = $soft;
        }

        $registry = new ResourceRegistry();
        $describe = static fn (string $class, array $p): ResourceAPI => ResourceAPI::make($class)
            ->fields(array_values(array_unique($p['columns'] ?? [])))
            ->filterable(($p['filter'] ?? []) === [] ? false : array_values(array_unique($p['filter'])))
            ->sortable(($p['sort'] ?? []) === [] ? false : array_values(array_unique($p['sort'])))
            ->searchable($p['search'] ?? [])
            ->include(array_values(array_unique($p['include'] ?? [])))
            ->paginate(static::perPage());

        foreach ($related as $class => $p) {
            $registry->registerModel($describe($class, $p));
        }

        $resource = $describe(static::modelClass(), $main);
        $registry->registerModel($resource);

        return ['resource' => $resource, 'registry' => $registry, 'include' => implode(',', array_keys($include))];
    }
}
