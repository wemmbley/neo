<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins;

use Modules\Admin\Admin;
use Modules\Admin\Plugins\Analytics\AnalyticsPlugin;
use Modules\Admin\Plugins\Logs\LogsPlugin;
use Modules\Admin\Plugins\Performance\PerformancePlugin;
use Modules\Admin\Plugins\Profiler\ProfilerPlugin;
use Modules\Admin\Plugins\Queues\QueuesPlugin;
use Neo\Network\Http\Facades\Route;

/**
 * Реестр плагинов админки (раздел «Мониторинг»). Читает config admin.plugins один раз на процесс.
 *
 * Встроенные: analytics, performance, logs, queues. Свои: 'id' => ['class' => MyPlugin::class].
 */
final class PluginManager
{
    /** @var array<string, class-string<Plugin>> */
    public const BUILTIN = [
        'analytics' => AnalyticsPlugin::class,
        'performance' => PerformancePlugin::class,
        'logs' => LogsPlugin::class,
        'profiler' => ProfilerPlugin::class,
        'queues' => QueuesPlugin::class,
    ];

    /**
     * Отсеки бокового меню, которые наполняют плагины: ключ => [порядок отсека в меню, ключ перевода заголовка].
     * Меньше — выше. Порядок остальных отсеков: MenuSection::order().
     */
    public const SECTIONS = [
        'marketing' => [30, 'monitor::plugins.sections.marketing'],
        'queues' => [40, 'monitor::plugins.sections.queues'],
        'monitoring' => [60, 'monitor::plugins.sections.monitoring'],
    ];

    /** @var array<string, Plugin>|null */
    private static ?array $plugins = null;

    private static bool $booted = false;

    /** @return array<string, Plugin> включённые плагины по порядку меню */
    public static function all(): array
    {
        if (self::$plugins !== null) {
            return self::$plugins;
        }

        $classes = self::BUILTIN;

        foreach ((array) config('admin.plugins', []) as $id => $settings) {
            if (is_array($settings) && isset($settings['class']) && is_string($settings['class'])) {
                $classes[(string) $id] = $settings['class'];
            }
        }

        $list = [];

        foreach ($classes as $id => $class) {
            if (!class_exists($class) || !is_subclass_of($class, Plugin::class)) {
                continue;
            }

            $plugin = new $class();

            if ($plugin->enabled()) {
                $list[$plugin->id()] = $plugin;
            }
        }

        uasort($list, static fn (Plugin $a, Plugin $b): int => $a->order() <=> $b->order());

        return self::$plugins = $list;
    }

    public static function find(string $id): ?Plugin
    {
        return self::all()[$id] ?? null;
    }

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        foreach (self::all() as $plugin) {
            $plugin->boot();
        }
    }

    /** Маршруты страниц: вызывается из routes.php внутри группы админки, ДО «/{resource}». */
    public static function routes(): void
    {
        if (self::all() === []) {
            return;
        }

        Route::post('/monitoring/{plugin}/layout', [Http\LayoutController::class, 'save'])->name('monitoring.layout');
        Route::delete('/monitoring/{plugin}/layout', [Http\LayoutController::class, 'reset'])->name('monitoring.layout.reset');

        foreach (self::all() as $plugin) {
            $plugin->routes();
        }
    }

    /** Публичные маршруты (вне группы админки). */
    public static function publicRoutes(): void
    {
        foreach (self::all() as $plugin) {
            $plugin->publicRoutes();
        }
    }

    /**
     * Отсеки меню, которые дают плагины («Маркетинг», «Очереди», «Мониторинг»): порядок отсека => отсек.
     * Отсек без доступных пользователю плагинов не показывается.
     *
     * @return array<int, array{title: string, items: list<array<string, mixed>>}>
     */
    public static function menuSections(Admin $admin): array
    {
        $path = '/' . trim($admin->request->path(), '/');
        $grouped = [];

        foreach (self::all() as $plugin) {
            if ($plugin->can($admin)) {
                $key = array_key_exists($plugin->section(), self::SECTIONS) ? $plugin->section() : 'monitoring';
                $grouped[$key] = [...($grouped[$key] ?? []), ...$plugin->menu($admin, $path)];
            }
        }

        $out = [];

        foreach (self::SECTIONS as $key => [$order, $title]) {
            if (!empty($grouped[$key])) {
                $out[$order] = ['title' => (string) __($title), 'items' => $grouped[$key]];
            }
        }

        return $out;
    }

    /** Для тестов и admin:flush. */
    public static function flush(): void
    {
        self::$plugins = null;
        self::$booted = false;
    }
}
