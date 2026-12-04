<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Workspace;

use Modules\Admin\Plugins\Plugin;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Network\Http\Request;
use Throwable;

/** Раскладка в таблице admin_user_layouts: следует за администратором на любое устройство. */
final class DatabaseLayoutStore implements LayoutStore
{
    private const TABLE = 'admin_user_layouts';

    public function get(Plugin $plugin, Request $request): ?array
    {
        $user = self::user($request);

        if ($user === null) {
            return null;
        }

        try {
            $row = $this->table()->where('user_id', $user)->where('plugin', $plugin->id())->first();
        } catch (Throwable) {
            # Миграция ещё не применена: страница работает с раскладкой по умолчанию.
            return null;
        }

        $data = $row === null ? null : json_decode((string) $row['layout'], true);

        return is_array($data) ? $data : null;
    }

    public function put(Plugin $plugin, Request $request, array $layout): void
    {
        $user = self::user($request) ?? throw new \RuntimeException('Нет пользователя для сохранения раскладки.');

        $this->table()->upsert([[
            'user_id' => $user,
            'plugin' => $plugin->id(),
            'layout' => json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => time(),
        ]], ['user_id', 'plugin'], ['layout', 'updated_at']);
    }

    public function forget(Plugin $plugin, Request $request): void
    {
        $user = self::user($request);

        $user !== null && $this->table()->where('user_id', $user)->where('plugin', $plugin->id())->delete();
    }

    private function table(): \Neo\Information\Persistence\Database\Query\Builder
    {
        return kernel(DatabaseManager::class)->table(self::TABLE);
    }

    public static function user(Request $request): ?string
    {
        $user = $request->user(config('admin.guard'));

        if ($user === null) {
            return null;
        }

        $id = method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : ($user->id ?? null);

        return $id === null ? null : (string) $id;
    }
}
