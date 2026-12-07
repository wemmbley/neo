<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

/**
 * Базовая аналитика сайта: подключает трекер Compilers (wex-monitoring-tracker) к страницам темы, если в админке включён плагин
 * «Аналитика» (он же принимает события и показывает отчёты). Трекер собирает просмотры, клики, rage/dead clicks, глубину
 * прокрутки, ошибки JS, Web Vitals, формы (без значений полей), переходы по внешним ссылкам и скачивания.
 * Свои события: атрибут data-track="имя" на любом элементе (data-track-ключ="значение" добавляет свойства).
 * Файл трекера кладётся в public/Resources/JS/wex-monitoring-tracker.min.js.
 */
final class Tracking
{
    /** Готовый <script> трекера или пустая строка (плагин выключен, предпросмотр, закрытый от индексации сайт). */
    public static function snippet(bool $preview = false): string
    {
        $class = '\\Modules\\Admin\\Plugins\\PluginManager';

        if ($preview || !class_exists($class) || !(bool) config('cms.tracking.enabled', true)) {
            return '';
        }

        try {
            $plugin = $class::find('analytics');
        } catch (\Throwable) {
            return '';
        }

        if ($plugin === null || !method_exists($plugin, 'collectUrl')) {
            return '';
        }

        $sites = (array) $plugin->settings('sites', []);
        $site = (string) ($sites[0] ?? $plugin->settings('site', '') ?: preg_replace('/[^a-z0-9_-]+/', '-', strtolower((string) config('app.name', 'site'))));
        $attrs = [
            'src' => resource('JS/wex-monitoring-tracker.min.js'),
            'data-endpoint' => $plugin->collectUrl(),
            'data-site' => $site,
            'data-dnt' => 'true',        # Do Not Track и Global Privacy Control уважаются
            'data-clicks' => 'true',
            'data-scroll' => 'true',
            'data-errors' => 'true',
            'data-vitals' => 'true',
            'data-forms' => 'true',
            'data-outbound' => 'true',
            'data-downloads' => 'true',
            'data-rage' => 'true',
            'data-dead' => 'true',
        ];

        $html = '';

        foreach ($attrs as $name => $value) {
            $html .= ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
        }

        return '<script' . $html . ' defer></script>';
    }
}
