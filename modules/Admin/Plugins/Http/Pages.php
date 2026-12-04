<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Http;

use Modules\Admin\Admin;
use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\PluginManager;
use Modules\Admin\Plugins\Workspace\LayoutManager;
use Modules\Admin\Registry;
use Neo\Network\Http\Request;

/**
 * Общая часть контроллеров плагинов: доступ, контекст админки и вывод страницы с раскладкой.
 */
final class Pages
{
    /**
     * Администратор и плагин; 404, если плагин выключен, 403, если у пользователя нет права.
     *
     * @return array{0: Admin, 1: Plugin}
     */
    public static function open(Request $request, string $pluginId): array
    {
        $plugin = PluginManager::find($pluginId) ?? abort(404);
        $admin = new Admin($request, kernel(Registry::class));

        abort_unless($plugin->can($admin), 403);

        return [$admin, $plugin];
    }

    /**
     * Страница плагина в каркасе админки.
     *
     * @param array<string, mixed> $data
     */
    public static function render(Request $request, Admin $admin, Plugin $plugin, string $view, array $data = [], ?string $title = null, ?string $tab = null): string
    {
        $layout = LayoutManager::resolve($plugin, $request);

        # Адрес вида /queues/failed открывает нужную вкладку, даже если администратор её спрятал (раскладка при этом не меняется).
        if ($tab !== null) {
            foreach ($layout['tabs'] as $i => $t) {
                if ($t['id'] === $tab) {
                    $layout['tabs'][$i]['visible'] = true;
                    $layout['active'] = $tab;
                }
            }
        }

        return (string) view($view, $data + [
            'admin' => $admin,
            'plugin' => $plugin,
            'menu' => $admin->menu(),
            'flash' => session('admin_flash'),
            'title' => $title ?? $plugin->label(),
            'tr' => static fn (string $key): string => (string) __('monitor::plugins.ws.' . $key),
            'layout' => $layout,
            'layoutJson' => json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            'wsI18n' => json_encode(self::i18n(), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG),
            'layoutUrl' => $admin->url('monitoring/' . $plugin->id() . '/layout'),
        ]);
    }

    /** Строки интерфейса настройки раскладки для admin-workspace.js. */
    private static function i18n(): array
    {
        $keys = ['hidden_tabs', 'hidden_widgets', 'nothing_hidden', 'saving', 'saved', 'save_failed', 'keep_one', 'reset_confirm'];

        return array_combine($keys, array_map(static fn (string $k): string => (string) __('monitor::plugins.ws.' . $k), $keys));
    }
}
