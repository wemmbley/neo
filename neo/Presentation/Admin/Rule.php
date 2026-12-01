<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

use Closure;
use Neo\Information\Persistence\ORM\Model;

/**
 * Правила, которых нет в валидаторе: уникальность и существование в БД.
 *
 *     Text::make('Email')->rules(['required', 'email', Rule::unique(User::class, 'email', $request->id())]);
 */
final class Rule
{
    /**
     * Значение не должно встречаться в колонке. $ignoreId — запись, которую не учитываем (при редактировании).
     *
     * @param class-string<Model> $model
     */
    public static function unique(string $model, string $column, int|string|null $ignoreId = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($model, $column, $ignoreId): void {
            if ($value === null || $value === '') {
                return;
            }

            $query = $model::query()->withTrashed()->where($column, '=', $value);

            if ($ignoreId !== null) {
                $query->where($model::metadata()->primaryColumn, '!=', $ignoreId);
            }

            if ($query->count() > 0) {
                $fail((string) __('admin::ui.validation.unique'));
            }
        };
    }

    /** Значение должно существовать в колонке (по умолчанию в первичном ключе). @param class-string<Model> $model */
    public static function exists(string $model, ?string $column = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($model, $column): void {
            if ($value === null || $value === '') {
                return;
            }

            $query = $model::query()->where($column ?? $model::metadata()->primaryColumn, '=', $value);

            if ($query->count() === 0) {
                $fail((string) __('admin::ui.validation.exists'));
            }
        };
    }
}
