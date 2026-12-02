<?php

declare(strict_types=1);

namespace Modules\Admin;

/**
 * Уведомления админки (заглушка). Источник — класс из config admin.notifications.provider с методом
 * `items(Admin $admin): array` (элементы: id, title, text?, time?, url?). Без источника список пуст.
 * Прочитанное хранится в сессии пользователя.
 */
final class Notifications
{
    private const KEY = 'admin_notifications_read';

    /** @return array{items: list<array<string, mixed>>, unread: int} */
    public static function summary(Admin $admin): array
    {
        $read = (array) session(self::KEY, []);
        $items = [];

        foreach (self::source($admin) as $item) {
            $item = (array) $item;
            $id = (string) ($item['id'] ?? md5(serialize($item)));
            $items[] = [
                'id' => $id,
                'title' => UI::text((string) ($item['title'] ?? '')),
                'text' => UI::text((string) ($item['text'] ?? '')),
                'time' => (string) ($item['time'] ?? ''),
                'url' => (string) ($item['url'] ?? ''),
                'read' => in_array($id, $read, true),
            ];
        }

        return ['items' => $items, 'unread' => count(array_filter($items, static fn (array $i): bool => !$i['read']))];
    }

    public static function markAllRead(Admin $admin): void
    {
        session([self::KEY => array_column(self::summary($admin)['items'], 'id')]);
    }

    /** @return array<int, mixed> */
    private static function source(Admin $admin): array
    {
        $class = config('admin.notifications.provider');

        if (!is_string($class) || !class_exists($class) || !method_exists($class, 'items')) {
            return [];
        }

        return (array) (new $class())->items($admin);
    }
}
