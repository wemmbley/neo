<?php

declare(strict_types=1);

namespace Modules\Admin;

use Neo\Network\Cookie\Cookie;
use Neo\Network\Http\Request;

/**
 * Тема оформления админки (код => подпись): `gutenberg` (по умолчанию, навигация как в WordPress) и `light` (прежний вид).
 * Выбор запоминается за администратором в таблице admin_user_layouts (строка plugin = «_ui») и дублируется в cookie,
 * поэтому тема переживает вход с другого устройства и работает, даже если таблицы ещё нет.
 *
 * Свои темы: config admin.themes — ключ => ['label', 'icon']. Шаблоны темы лежат в Views/Themes/{Код}/ (регистр как в имени папки)
 * либо в UI-директории приложения: {admin.ui}/Themes/{Код}/Menu/Toolbar.blade.php. Любой шаблон каркаса, которого нет в теме, берётся базовый.
 */
final class Theme
{
    public const COOKIE = 'admin_theme';
    private const SLOT = '_ui';

    /** @return array<string, array{code: string, label: string, icon: string}> */
    public static function all(): array
    {
        $out = [];

        foreach ((array) config('admin.themes', []) as $code => $item) {
            $item = (array) $item;
            $out[(string) $code] = [
                'code' => (string) $code,
                'label' => UI::text((string) ($item['label'] ?? ucfirst((string) $code))),
                'icon' => (string) ($item['icon'] ?? 'fa-solid fa-palette'),
            ];
        }

        return $out;
    }

    public static function default(): string
    {
        $code = (string) config('admin.theme', 'gutenberg');

        return isset(self::all()[$code]) ? $code : (string) (array_key_first(self::all()) ?? 'light');
    }

    /** Тема запроса: сохранённая за пользователем, иначе cookie, иначе по умолчанию. */
    public static function resolve(Request $request): string
    {
        $all = self::all();
        $saved = self::stored($request);

        if ($saved !== null && isset($all[$saved])) {
            return $saved;
        }

        $cookie = $request->cookie(self::COOKIE);

        return is_string($cookie) && isset($all[$cookie]) ? $cookie : self::default();
    }

    /** Запоминает выбор: за пользователем (БД, если доступна) и в cookie устройства. */
    public static function remember(Request $request, string $code): bool
    {
        if (!isset(self::all()[$code])) {
            return false;
        }

        Cookie::forever(self::COOKIE, $code, ['path' => '/' . trim((string) config('admin.url', 'admin'), '/')]);

        $user = self::user($request);

        if ($user !== null) {
            try {
                self::table()->upsert([[
                    'user_id' => $user,
                    'plugin' => self::SLOT,
                    'layout' => json_encode(['theme' => $code]),
                    'updated_at' => time(),
                ]], ['user_id', 'plugin'], ['layout', 'updated_at']);
            } catch (\Throwable) {
                # Таблицы ещё нет: хватит cookie.
            }
        }

        return true;
    }

    private static function stored(Request $request): ?string
    {
        $user = self::user($request);

        if ($user === null) {
            return null;
        }

        try {
            $row = self::table()->where('user_id', $user)->where('plugin', self::SLOT)->first();
        } catch (\Throwable) {
            return null;
        }

        $data = $row === null ? null : json_decode((string) $row['layout'], true);

        return is_array($data) && is_string($data['theme'] ?? null) ? $data['theme'] : null;
    }

    private static function user(Request $request): ?string
    {
        try {
            return Plugins\Workspace\DatabaseLayoutStore::user($request);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function table(): \Neo\Information\Persistence\Database\Query\Builder
    {
        return kernel(\Neo\Information\Persistence\Database\DatabaseManager::class)->table('admin_user_layouts');
    }
}
