<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Jobs;

use Neo\Communication\Notification\AnonymousNotifiable;
use Neo\Communication\Notification\Notification;
use Neo\Communication\Notification\NotificationManager;
use Neo\Foundation\Queue\Job;

/**
 * Отправляет одно уведомление в один канал из очереди.
 * Получатель хранится ссылкой (класс + id), а не объектом: в очередь не попадает вся модель.
 */
final class SendNotificationJob extends Job
{
    public int $tries = 3;

    /** @var int|list<int> */
    public int|array $backoff = [10, 60, 300];

    /** @param array<string, mixed> $routes только для AnonymousNotifiable */
    public function __construct(
        public Notification $notification,
        public string $notifiableType,
        public string|int|null $notifiableId,
        public array $routes,
        public string $channel,
    ) {}

    public function handle(NotificationManager $manager): void
    {
        $notifiable = $this->notifiable();

        if ($notifiable === null) {
            return; // получатель удалён, пока уведомление ждало в очереди
        }

        $manager->sendChannel($notifiable, $this->notification, $this->channel);
    }

    private function notifiable(): ?object
    {
        if ($this->notifiableType === AnonymousNotifiable::class) {
            $anonymous = new AnonymousNotifiable();
            $anonymous->routes = $this->routes;

            return $anonymous;
        }

        if ($this->notifiableId === null || !method_exists($this->notifiableType, 'find')) {
            return null;
        }

        return $this->notifiableType::find($this->notifiableId);
    }
}
