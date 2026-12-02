<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Channels;

use Neo\Communication\Notification\Notification;

/**
 * Канал `file`: одна JSON-строка на уведомление в файл (по умолчанию app/Storage/Logs/notifications.log).
 * Удобен для аудита и для разработки. Данные: toFile() (строка или массив), иначе toArray().
 */
final class FileChannel implements Channel
{
    public function __construct(private readonly string $path) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $payload = method_exists($notification, 'toFile')
            ? $notification->toFile($notifiable)
            : $notification->toArray($notifiable);

        $dir = dirname($this->path);

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $line = json_encode([
            'time' => date('c'),
            'id' => $notification->id,
            'type' => $notification::class,
            'notifiable' => $notifiable::class . '#' . (string) $notifiable->routeNotificationFor('file'),
            'data' => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        file_put_contents($this->path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
