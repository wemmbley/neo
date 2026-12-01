<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\ORM;

use Closure;
use Neo\Information\Persistence\Database\Query\Builder as QueryBuilder;
use Neo\Information\Persistence\ORM\Casts\DateCaster;
use Neo\Information\Persistence\ORM\Exceptions\ModelNotFoundException;

/**
 * Query builder модели. Всё, чего здесь нет (where, orderBy, count, pluck ...),
 * проксируется в Database Builder; цепочки остаются на этом классе.
 *
 * @template TModel of Model
 * @mixin QueryBuilder
 */
class Builder
{
    /** Классы пагинаторов (Laravel-совместимые конструкторы). Менять через usePaginators(). */
    private static string $lengthAwarePaginator = 'Neo\\Information\\Collection\\LengthAwarePaginator';
    private static string $simplePaginator = 'Neo\\Information\\Collection\\Paginator';

    /** @var array<int|string, string|Closure|null> */
    private array $eagerLoad;

    /** @param TModel $model */
    public function __construct(private readonly Model $model, private QueryBuilder $query)
    {
        $this->eagerLoad = $model->getWith();
    }

    /** @var array<string, Closure> расширения запроса: `Builder::macro('filter', fn (array $params) => ...)` */
    private static array $macros = [];

    /**
     * Добавляет метод всем запросам моделей. Замыкание получает $this = Builder, поэтому внутри
     * доступны getModel(), toBase() и цепочки. Так модули (ResourceAPI: `Post::filter($params)`)
     * расширяют ORM, не вшиваясь в неё.
     */
    public static function macro(string $name, Closure $macro): void
    {
        self::$macros[$name] = $macro;
    }

    public static function hasMacro(string $name): bool
    {
        return isset(self::$macros[$name]);
    }

    public static function usePaginators(string $lengthAware, string $simple): void
    {
        self::$lengthAwarePaginator = $lengthAware;
        self::$simplePaginator = $simple;
    }

    public function getModel(): Model
    {
        return $this->model;
    }

    public function toBase(): QueryBuilder
    {
        return $this->query;
    }

    # ------------------------------------------------------- soft deletes

    /** Скрыть помеченные удалёнными (вызывает Model::query() для моделей с #[SoftDeletes]). */
    public function applySoftDeleteScope(): static
    {
        $column = $this->softColumn();

        if ($column !== null) {
            $this->query->wheres[] = ['type' => 'null', 'column' => $column, 'boolean' => 'and', 'not' => false, 'soft' => true];
        }

        return $this;
    }

    /** Вместе с удалёнными. */
    public function withTrashed(): static
    {
        $this->query->wheres = array_values(array_filter($this->query->wheres, static fn (array $w) => empty($w['soft'])));

        return $this;
    }

    /** Только удалённые. */
    public function onlyTrashed(): static
    {
        $this->withTrashed();
        $column = $this->softColumn();

        if ($column === null) {
            throw new \LogicException(get_class($this->model) . ' не использует #[SoftDeletes].');
        }

        $this->query->whereNotNull($column);

        return $this;
    }

    /** Без удалённых (значение по умолчанию; нужно после withTrashed()). */
    public function withoutTrashed(): static
    {
        return $this->withTrashed()->applySoftDeleteScope();
    }

    private function softColumn(): ?string
    {
        $column = $this->model::metadata()->softDeleteColumn;

        return $column === null ? null : $this->model->getTable() . '.' . $column;
    }

    /**
     * Загрузить отношения сразу, одним запросом на отношение.
     *
     *     Post::with('author', 'comments.user')->get();
     *     Post::with(['comments' => fn (Builder $q) => $q->where('approved', true)])->get();
     */
    public function with(string|array ...$relations): static
    {
        $this->eagerLoad = [...$this->eagerLoad, ...EagerLoader::normalize($relations)];

        return $this;
    }

    /** Сбросить все eager-загрузки, включая Model::$with. */
    public function withoutEagerLoads(): static
    {
        $this->eagerLoad = [];

        return $this;
    }

    /**
     * Догрузить отношения для уже готовых моделей (вызывается из Collection::load()).
     *
     * @param  list<Model> $models
     * @return list<Model>
     */
    public function eagerLoadRelations(array $models): array
    {
        EagerLoader::load($models, $this->eagerLoad);

        return $models;
    }

    /** Условие по первичному ключу: один ключ или список. */
    public function whereKey(mixed $id): static
    {
        $column = $this->model->getQualifiedKeyName();

        return is_array($id) ? $this->whereIn($column, $id) : $this->where($column, '=', $id);
    }

    public function without(string ...$relations): static
    {
        $this->eagerLoad = array_filter(
            $this->eagerLoad,
            static fn ($value, $key) => !in_array(is_int($key) ? $value : $key, $relations, true),
            ARRAY_FILTER_USE_BOTH,
        );

        return $this;
    }

    /** @return list<TModel> */
    public function getModels(): array
    {
        $models = $this->hydrate($this->query->get());

        EagerLoader::load($models, $this->eagerLoad);

        return $models;
    }

    /** Коллекция моделей (класс задаётся Model::useCollection()). */
    public function get(): mixed
    {
        return $this->model->newCollection($this->getModels());
    }

    /** @return list<TModel> */
    public function hydrate(array $rows): array
    {
        return array_map(fn (array $row) => $this->model->newFromRow($row), $rows);
    }

    /** @return TModel|null */
    public function first(): ?Model
    {
        $row = $this->query->first();

        if ($row === null) {
            return null;
        }

        $model = $this->model->newFromRow($row);
        EagerLoader::load([$model], $this->eagerLoad);

        return $model;
    }

    /** @return TModel|null */
    public function find(int|string $id): ?Model
    {
        return (clone $this)->where($this->model->getQualifiedKeyName(), '=', $id)->first();
    }

    /** @return TModel */
    public function findOrFail(int|string $id): Model
    {
        return $this->find($id) ?? throw new ModelNotFoundException($this->model::class, $id);
    }

    /** @return TModel */
    public function firstOrFail(): Model
    {
        return $this->first() ?? throw new ModelNotFoundException($this->model::class);
    }

    /** @return TModel */
    public function create(array $attributes): Model
    {
        $model = $this->model->newInstance($attributes);
        $model->save();

        return $model;
    }

    /** @return TModel */
    public function firstOrCreate(array $attributes, array $values = []): Model
    {
        return (clone $this)->where($attributes)->first() ?? $this->create([...$attributes, ...$values]);
    }

    /** @return TModel */
    public function updateOrCreate(array $attributes, array $values = []): Model
    {
        $model = (clone $this)->where($attributes)->first();

        if ($model === null) {
            return $this->create([...$attributes, ...$values]);
        }

        $model->update($values);

        return $model;
    }

    # ------------------------------------------------- массовые записи

    /**
     * Массовое удаление. Для моделей с #[SoftDeletes] это мягкое удаление (ставит метку),
     * а не физический DELETE: раньше `User::where(...)->delete()` стирал строки в обход SoftDeletes.
     * Физически: forceDelete().
     */
    public function delete(): int
    {
        $column = $this->model::metadata()->softDeleteColumn;

        return $column === null
            ? $this->query->delete()
            : $this->query->update([$column => date(DateCaster::FORMAT)]);
    }

    /** Физическое массовое удаление (в обход мягкого). */
    public function forceDelete(): int
    {
        return $this->query->delete();
    }

    /** Вернуть мягко удалённые записи, подходящие под условия. */
    public function restore(): int
    {
        $column = $this->model::metadata()->softDeleteColumn;

        if ($column === null) {
            throw new \LogicException(get_class($this->model) . ' не использует #[SoftDeletes].');
        }

        return (clone $this)->onlyTrashed()->toBase()->update([$column => null]);
    }

    /**
     * Массовое обновление: ключи могут быть именами свойств ($emailVerifiedAt) или колонок;
     * updated_at обновляется, как при save().
     *
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        $mapped = [];

        foreach ($values as $key => $value) {
            $mapped[$this->columnFor((string) $key)] = $value;
        }

        if ($this->model::metadata()->timestamps && !array_key_exists('updated_at', $mapped)) {
            $mapped['updated_at'] = date(DateCaster::FORMAT);
        }

        return $this->query->update($mapped);
    }

    # ------------------------------------------------- свойства → колонки

    /** Методы, у которых первый аргумент это колонка (или массив колонка => значение у where). */
    private const COLUMN_FIRST = [
        'where', 'orwhere', 'wherein', 'wherenotin', 'wherenull', 'wherenotnull', 'wherebetween',
        'orderby', 'orderbydesc', 'latest', 'oldest', 'value', 'sum', 'max', 'min', 'avg', 'count',
        'increment', 'decrement',
    ];

    /** Все аргументы это колонки. */
    private const COLUMN_ALL = ['select', 'addselect', 'groupby'];

    /**
     * Имя свойства модели → имя колонки: `User::where('emailVerifiedAt', ...)` работает так же,
     * как `where('email_verified_at', ...)`. Выражения (`users.id`, `count(*)`, `a as b`) не трогаются.
     */
    public function columnFor(string $key): string
    {
        if ($key === '*' || strpbrk($key, '. (') !== false) {
            return $key;
        }

        $field = $this->model::metadata()->fields[$key] ?? null;

        return $field === null ? $key : $field->column;
    }

    /** @param array<int|string, mixed> $args */
    private function mapColumnArguments(string $method, array $args): array
    {
        $name = strtolower($method);

        if (in_array($name, self::COLUMN_ALL, true)) {
            return array_map(fn (mixed $a) => is_string($a) ? $this->columnFor($a) : $a, $args);
        }

        if ($name === 'wherecolumn') {
            foreach ([0, 2] as $i) {
                isset($args[$i]) && is_string($args[$i]) && $args[$i] = $this->columnFor($args[$i]);
            }

            return $args;
        }

        if ($name === 'pluck') {
            foreach ([0, 1] as $i) {
                isset($args[$i]) && is_string($args[$i]) && $args[$i] = $this->columnFor($args[$i]);
            }

            return $args;
        }

        if (!in_array($name, self::COLUMN_FIRST, true) || !isset($args[0])) {
            return $args;
        }

        if (is_string($args[0])) {
            $args[0] = $this->columnFor($args[0]);
        } elseif (is_array($args[0])) {
            $mapped = [];

            foreach ($args[0] as $k => $v) {
                $mapped[is_string($k) ? $this->columnFor($k) : $k] = $v;
            }

            $args[0] = $mapped;
        }

        return $args;
    }

    # ------------------------------------------------------------ pagination

    /**
     * Страница с общим числом элементов: два запроса (count и выборка страницы).
     * Использует пагинатор коллекции: new LengthAwarePaginator($items, $total, $perPage, $page, $options).
     */
    public function paginate(int $perPage = 15, ?int $page = null, array $options = [], string $pageName = 'page'): object
    {
        $class = self::$lengthAwarePaginator;

        $page ??= (int) $class::resolveCurrentPage($pageName);
        $options += ['path' => $class::resolveCurrentPath(), 'pageName' => $pageName];

        $total = $this->query->count();
        $items = $total > 0
            ? (clone $this)->forPage($page, $perPage)->get()
            : $this->model->newCollection();

        return new $class($items, $total, $perPage, $page, $options);
    }

    /** Страница без count: запрашивается на одну запись больше, чтобы узнать, есть ли следующая. */
    public function simplePaginate(int $perPage = 15, ?int $page = null, array $options = [], string $pageName = 'page'): object
    {
        $class = self::$simplePaginator;

        $page ??= (int) $class::resolveCurrentPage($pageName);
        $options += ['path' => $class::resolveCurrentPath(), 'pageName' => $pageName];

        $items = (clone $this)->offset(($page - 1) * $perPage)->limit($perPage + 1)->get();

        return new $class($items, $perPage, $page, $options);
    }

    public function __clone()
    {
        # Цепочки не должны делить состояние базового билдера.
        $this->query = clone $this->query;
    }

    public function __call(string $method, array $args): mixed
    {
        if (isset(self::$macros[$method])) {
            return (self::$macros[$method])->call($this, ...$args);
        }

        $result = $this->query->{$method}(...$this->mapColumnArguments($method, $args));

        return $result instanceof QueryBuilder ? $this : $result;
    }
}
