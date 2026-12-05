<?php

declare(strict_types=1);

use Modules\CMS\Services\Settings;

if (!function_exists('cms_setting')) {
    /**
     * Настройка CMS: cms_setting('site.site_name', 'Neo'), cms_setting('comments.moderate_all').
     * Для шаблонов темы и страниц.
     */
    function cms_setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}
