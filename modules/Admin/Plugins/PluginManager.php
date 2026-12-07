<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins;

use Modules\Admin\Admin;
use Modules\Admin\AdminMenu;
use Modules\Admin\Plugins\Analytics\AnalyticsPlugin;
use Modules\Admin\Plugins\Logs\LogsPlugin;
use Modules\Admin\Plugins\Performance\PerformancePlugin;
use Modules\Admin\Plugins\Profiler\ProfilerPlugin;
use Modules\Admin\Plugins\Queues\QueuesPlugin;
use Neo\Network\Http\Facades\Route;

/**
 * Реестр плагинов админки (список «Система → Мониторинг» в меню). Читает config admin.plugins один раз на процесс.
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
     * Куда плагин кладёт пункт (Plugin::section()): ключ => [порядок, ключ перевода]. В меню «marketing» и «monitoring» —
     * это список «Мониторинг», «queues» — список «Очереди» (оба внутри «Система»); см. menuSections().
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
     * Пункты плагинов в боковом меню: всё живёт в выпадающем списке «Система» двумя вложенными списками —
     * «Очереди» и «Мониторинг» (аналитика, производительность, логи, профилировщик). Список «Система» один на всё меню:
     * сюда же модули кладут свои пункты (слот `system`), AdminMenu их сливает. Группа без доступных пользователю плагинов не показывается.
     *
     * Возвращает порядок отсека => отсек (отсек без заголовка встаёт в общий список меню).
     *
     * @return array<int, array{title: ?string, items: list<array<string, mixed>>}>
     */
    public static function menuSections(Admin $admin): array
    {
        $path = '/' . trim($admin->request->path(), '/');
        $grouped = ['analytics' => [], 'queues' => [], 'monitoring' => []];

        foreach (self::all() as $plugin) {
            if (!$plugin->can($admin)) {
                continue;
            }

            # Аналитика отдельная вкладка главного меню; очереди вложены в «Мониторинг»; остальное в «Мониторинге».
            $key = match ($plugin->section()) {
                'marketing' => 'analytics',
                'queues' => 'queues',
                default => 'monitoring',
            };

            foreach ($plugin->menu($admin, $path) as $node) {
                $node['pos'] ??= $plugin->order();
                $grouped[$key][] = $node;
            }
        }

        $group = static fn (string $title, string $icon, array $items, int $pos): array => [
            'type' => 'group', 'title' => (string) __($title), 'icon' => '<i class="' . $icon . '"></i>',
            'active' => in_array(true, array_column($items, 'active'), true),
            'badged' => false, 'dot' => null, 'slot' => null, 'pos' => $pos, 'items' => $items,
        ];

        $sections = [];

        # Аналитика: своя вкладка главного меню (после «Внешнего вида», до «Мониторинга»).
        if ($grouped['analytics'] !== []) {
            $sections[27] = ['title' => null, 'items' => [$group('monitor::plugins.sections.analytics', 'fa-solid fa-chart-pie', $grouped['analytics'], 50)]];
        }

        # Мониторинг: вкладка главного меню перед «Система»; очереди вложены внутрь отдельным списком.
        $monitoring = $grouped['monitoring'];
        $grouped['queues'] !== [] && $monitoring[] = $group('monitor::plugins.sections.queues', 'fa-solid fa-layer-group', $grouped['queues'], 100);

        if ($monitoring !== []) {
            $sections[90] = ['title' => null, 'items' => [$group('monitor::plugins.sections.monitoring', 'fa-solid fa-chart-line', $monitoring, 50)]];
        }

        return $sections;
    }

    /** Для тестов и admin:flush. */
    public static function flush(): void
    {
        self::$plugins = null;
        self::$booted = false;
    }
}
