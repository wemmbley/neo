<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Channels;

use Neo\Communication\Notification\Notification;
use Neo\Network\Broker\BrokerManager;

/**
 * Канал `broker`: публикует уведомление в тему брокера `notifications.<id получателя>`.
 * Подписчики (WebSocket-шлюз, другой сервис) получают его мгновенно. Хранения нет: только живым подписчикам.
 * Данные: toBroker() или toArray().
 */
final class BrokerChannel implements Channel
{
    public function __construct(
        private readonly BrokerManager $broker,
        private readonly string $topicPrefix = 'notifications.',
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $data = method_exists($notification, 'toBroker')
            ? $notification->toBroker($notifiable)
            : $notification->toArray($notifiable);

        $this->broker->publish(
            $this->topicPrefix . (string) $notifiable->routeNotificationFor('broker'),
            json_encode(['id' => $notification->id, 'type' => $notification::class, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );
    }
}
