<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Workspace;

use Modules\Admin\Plugins\Plugin;
use Neo\Network\Http\Request;

/**
 * Личная раскладка плагина: объединяет описание (Workspace) с сохранёнными настройками администратора.
 *
 * Формат сохранённого (компактный, чтобы влезть в cookie):
 *     {"t": ["overview","routes"],            порядок ВСЕХ известных вкладок
 *      "h": ["routes"],                       спрятанные вкладки
 *      "w": {"overview": {"o": ["kpi","rps"], порядок виджетов вкладки
 *                         "h": ["rps"]}}}     спрятанные виджеты вкладки
 *
 * Всё, чего нет в описании (удалённый вкладка/виджет), отбрасывается; новое (вкладка, добавленная обновлением плагина)
 * появляется с настройкой по умолчанию. Поэтому обновление плагина не ломает чужие раскладки.
 */
final class LayoutManager
{
    private const MAX_ITEMS = 64;

    /**
     * @return array{tabs: list<array<string, mixed>>, active: string, custom: bool, storage: string}
     */
    public static function resolve(Plugin $plugin, Request $request): array
    {
        $tabs = $plugin->withRequest($request)->workspace()->tabs();
        $saved = self::store($plugin)->get($plugin, $request);
        $saved = is_array($saved) ? $saved : [];

        $order = self::ids($saved['t'] ?? []);
        $hidden = self::ids($saved['h'] ?? []);
        $prefs = is_array($saved['w'] ?? null) ? $saved['w'] : [];

        $out = [];

        foreach (self::ordered($order, array_keys($tabs)) as $id) {
            $tab = $tabs[$id];
            $known = in_array($id, $order, true);
            $pref = is_array($prefs[$id] ?? null) ? $prefs[$id] : [];
            $wOrder = self::ids($pref['o'] ?? []);
            $wHidden = self::ids($pref['h'] ?? []);
            $widgets = [];

            foreach (self::ordered($wOrder, array_keys($tab['widgets'])) as $wid) {
                $widget = $tab['widgets'][$wid];
                $widget['visible'] = in_array($wid, $wOrder, true) ? !in_array($wid, $wHidden, true) : $widget['visible'];
                $widgets[] = $widget;
            }

            $tab['widgets'] = $widgets;
            $tab['visible'] = $known ? !in_array($id, $hidden, true) : $tab['visible'];
            $out[] = $tab;
        }

        # Хотя бы одна вкладка должна быть видна, иначе страница пустая.
        if ($out !== [] && !in_array(true, array_column($out, 'visible'), true)) {
            $out[0]['visible'] = true;
        }

        $active = '';

        foreach ($out as $tab) {
            if ($tab['visible']) {
                $active = $tab['id'];
                break;
            }
        }

        return ['tabs' => $out, 'active' => $active, 'custom' => $saved !== [], 'storage' => $plugin->storage()];
    }

    /**
     * Проверяет присланную клиентом раскладку и приводит к компактному формату. Неизвестные id отбрасываются.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function sanitize(Plugin $plugin, array $input): array
    {
        $tabs = $plugin->workspace()->tabs();
        $known = array_keys($tabs);

        $order = array_values(array_intersect(self::ids($input['t'] ?? []), $known));
        $order = array_values(array_unique(array_merge($order, $known)));
        $hidden = array_values(array_intersect(self::ids($input['h'] ?? []), $known));

        if (count($hidden) >= count($known)) {
            $hidden = [];
        }

        $widgets = [];
        $raw = is_array($input['w'] ?? null) ? $input['w'] : [];

        foreach ($tabs as $id => $tab) {
            $pref = is_array($raw[$id] ?? null) ? $raw[$id] : [];
            $wKnown = array_keys($tab['widgets']);
            $wOrder = array_values(array_unique(array_merge(array_values(array_intersect(self::ids($pref['o'] ?? []), $wKnown)), $wKnown)));
            $wHidden = array_values(array_intersect(self::ids($pref['h'] ?? []), $wKnown));

            if ($wKnown !== []) {
                $widgets[$id] = ['o' => $wOrder, 'h' => $wHidden];
            }
        }

        return ['t' => $order, 'h' => $hidden, 'w' => $widgets];
    }

    public static function store(Plugin $plugin): LayoutStore
    {
        static $database = null, $cookie = null;

        return $plugin->storage() === 'cookie'
            ? ($cookie ??= new CookieLayoutStore())
            : ($database ??= new DatabaseLayoutStore());
    }

    /**
     * Сначала сохранённый порядок (только известные id), затем остальные в порядке описания.
     *
     * @param list<string> $saved
     * @param list<string> $known
     * @return list<string>
     */
    private static function ordered(array $saved, array $known): array
    {
        return array_values(array_unique(array_merge(array_values(array_intersect($saved, $known)), $known)));
    }

    /** @return list<string> */
    private static function ids(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $ids = [];

        foreach (array_slice($value, 0, self::MAX_ITEMS) as $item) {
            if (is_string($item) && preg_match('/^[a-z0-9_-]{1,40}$/i', $item) === 1) {
                $ids[] = $item;
            }
        }

        return $ids;
    }
}
