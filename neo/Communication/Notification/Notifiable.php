<?php

declare(strict_types=1);

namespace Neo\Communication\Notification;

use Neo\Information\Persistence\Database\DatabaseManager;

/**
 * Подключите к модели (например User), чтобы она умела получать уведомления:
 *
 *   class User extends Model { use Notifiable; }
 *
 *   $user->notify(new InvoicePaid(5, '1 200 ₽'));
 *   $user->unreadNotifications();       // список непрочитанных из БД
 *   $user->markNotificationsAsRead();
 *
 * Куда слать по каналам (переопределяется в модели):
 *   mail     routeNotificationForMail()      по умолчанию $this->email
 *   telegram routeNotificationForTelegram()  по умолчанию $this->telegram_chat_id
 *   database / file / broker — идентификатор самой модели ($this->id)
 */
trait Notifiable
{
    public function notify(Notification $notification): void
    {
        kernel(NotificationManager::class)->send($this, $notification);
    }

    /** Отправить сразу, мимо очереди, даже если уведомление ShouldQueue. */
    public function notifyNow(Notification $notification): void
    {
        kernel(NotificationManager::class)->sendNow($this, $notification);
    }

    public function routeNotificationFor(string $channel): mixed
    {
        $method = 'routeNotificationFor' . ucfirst($channel);

        if (method_exists($this, $method)) {
            return $this->{$method}();
        }

        return match ($channel) {
            'mail' => $this->email ?? null,
            'telegram' => $this->telegram_chat_id ?? null,
            default => $this->id ?? null,
        };
    }

    /** @return list<array<string, mixed>> */
    public function notifications(int $limit = 50): array
    {
        return $this->notificationQuery()->orderByDesc('created_at')->limit($limit)->get();
    }

    /** @return list<array<string, mixed>> */
    public function unreadNotifications(int $limit = 50): array
    {
        return $this->notificationQuery()->whereNull('read_at')->orderByDesc('created_at')->limit($limit)->get();
    }

    public function markNotificationsAsRead(): int
    {
        return $this->notificationQuery()->whereNull('read_at')->update(['read_at' => date('Y-m-d H:i:s')]);
    }

    private function notificationQuery(): \Neo\Information\Persistence\Database\Query\Builder
    {
        $config = (array) config('notifications.database', []);

        return kernel(DatabaseManager::class)
            ->connection($config['connection'] ?? null)
            ->table((string) ($config['table'] ?? 'notifications'))
            ->where('notifiable_type', static::class)
            ->where('notifiable_id', (string) ($this->id ?? ''));
    }
}
