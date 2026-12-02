<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Channels;

use Neo\Communication\Notification\Notification;
use Neo\Information\Persistence\Database\DatabaseManager;

/**
 * Канал `database`: история уведомлений пользователя в таблице `notifications`
 * (read_at = null пока не прочитано). Данные: toDatabase() или toArray().
 */
final class DatabaseChannel implements Channel
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly array $config = [],
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $data = method_exists($notification, 'toDatabase')
            ? $notification->toDatabase($notifiable)
            : $notification->toArray($notifiable);

        $id = $notifiable->routeNotificationFor('database');

        $this->db->connection($this->config['connection'] ?? null)
            ->table((string) ($this->config['table'] ?? 'notifications'))
            ->insert([
                'id' => (string) $notification->id,
                'type' => $notification::class,
                'notifiable_type' => $notifiable::class,
                'notifiable_id' => (string) $id,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'read_at' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
    }
}
