<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Workspace;

use Modules\Admin\Plugins\Plugin;
use Neo\Network\Cookie\Cookie;
use Neo\Network\Http\Request;

/**
 * Раскладка в cookie браузера: без таблицы, но привязана к устройству.
 * Cookie шифруется группой middleware admin (EncryptCookies). Лимит браузера ~4 КБ, поэтому формат компактный.
 */
final class CookieLayoutStore implements LayoutStore
{
    private const MAX_BYTES = 3400;

    public function get(Plugin $plugin, Request $request): ?array
    {
        $raw = $request->cookie(self::name($plugin));
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return is_array($data) ? $data : null;
    }

    public function put(Plugin $plugin, Request $request, array $layout): void
    {
        $json = (string) json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (strlen($json) > self::MAX_BYTES) {
            throw new \LengthException('Раскладка не помещается в cookie: переключите плагин на storage = database.');
        }

        Cookie::forever(self::name($plugin), $json, ['path' => '/' . trim((string) config('admin.url', 'admin'), '/')]);
    }

    public function forget(Plugin $plugin, Request $request): void
    {
        Cookie::forget(self::name($plugin), ['path' => '/' . trim((string) config('admin.url', 'admin'), '/')]);
    }

    private static function name(Plugin $plugin): string
    {
        return 'admin_ws_' . $plugin->id();
    }
}
