<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Setting;

/**
 * Настройки CMS по группам (site, comments). Значения по умолчанию лежат в config cms.settings.{группа},
 * то, что сохранили в админке, поверх них. В шаблонах: cms_setting('site.site_name', 'запасное значение').
 */
final class Settings
{
    /**
     * Все настройки группы (по умолчанию + сохранённое).
     *
     * @return array<string, mixed>
     */
    public static function group(string $name): array
    {
        $defaults = (array) config('cms.settings.' . $name, []);

        try {
            $row = Setting::query()->where('name', $name)->first();
        } catch (\Throwable) {
            return $defaults;   // таблицы ещё нет (до миграции): работаем на значениях по умолчанию
        }

        return $row instanceof Setting ? array_replace($defaults, $row->values()) : $defaults;
    }

    /** Одна настройка по ключу «группа.имя». Пустое значение (null) даёт $default. */
    public static function get(string $key, mixed $default = null): mixed
    {
        [$group, $name] = array_pad(explode('.', $key, 2), 2, '');
        $value = self::group($group)[$name] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }
}
