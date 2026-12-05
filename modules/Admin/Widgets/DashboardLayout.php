<?php

declare(strict_types=1);

namespace Modules\Admin\Widgets;

use Modules\Admin\Plugins\Workspace\DatabaseLayoutStore;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Network\Http\Request;
use Throwable;

/**
 * Личный порядок виджетов дашборда: у каждого администратора свой, хранится в БД (таблица admin_user_layouts, plugin = dashboard)
 * и следует за ним на любое устройство. Формат: {"o": ["ключ-виджета", ...]}, ключи — Widget::key().
 *
 * Сохранение без таблицы (миграция не применена) молча не работает, дашборд показывается в порядке по умолчанию.
 */
final class DashboardLayout
{
    public const ID = 'dashboard';

    private const TABLE = 'admin_user_layouts';
    private const MAX_ITEMS = 64;

    /** @return list<string> сохранённый порядок ключей виджетов (пусто — порядок по умолчанию) */
    public static function get(Request $request): array
    {
        $user = DatabaseLayoutStore::user($request);

        if ($user === null) {
            return [];
        }

        try {
            $row = self::table()->where('user_id', $user)->where('plugin', self::ID)->first();
        } catch (Throwable) {
            return [];
        }

        $data = $row === null ? null : json_decode((string) $row['layout'], true);

        return is_array($data) ? self::sanitize($data['o'] ?? []) : [];
    }

    /** @param list<string> $order */
    public static function put(Request $request, array $order): void
    {
        $user = DatabaseLayoutStore::user($request) ?? throw new \RuntimeException('Нет пользователя для сохранения раскладки.');

        self::table()->upsert([[
            'user_id' => $user,
            'plugin' => self::ID,
            'layout' => json_encode(['o' => $order], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => time(),
        ]], ['user_id', 'plugin'], ['layout', 'updated_at']);
    }

    public static function forget(Request $request): void
    {
        $user = DatabaseLayoutStore::user($request);

        $user !== null && self::table()->where('user_id', $user)->where('plugin', self::ID)->delete();
    }

    /**
     * Оставляет только ключи вида [a-z0-9_-]{1,120} без повторов.
     *
     * @return list<string>
     */
    public static function sanitize(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $ids = [];

        foreach (array_slice($value, 0, self::MAX_ITEMS) as $item) {
            if (is_string($item) && preg_match('/^[a-z0-9_-]{1,120}$/i', $item) === 1) {
                $ids[] = $item;
            }
        }

        return array_values(array_unique($ids));
    }

    private static function table(): \Neo\Information\Persistence\Database\Query\Builder
    {
        return kernel(DatabaseManager::class)->table(self::TABLE);
    }
}
