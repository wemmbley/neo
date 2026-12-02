<?php

declare(strict_types=1);

namespace Neo\Communication\Notification;

/**
 * Получатель «на лету», без модели: `Notification::route('mail', 'a@b.c')->notify(new X)`.
 */
final class AnonymousNotifiable
{
    /** @var array<string, mixed> */
    public array $routes = [];

    public function route(string $channel, mixed $route): self
    {
        $this->routes[$channel] = $route;

        return $this;
    }

    public function routeNotificationFor(string $channel): mixed
    {
        return $this->routes[$channel] ?? null;
    }

    public function notify(Notification $notification): void
    {
        kernel(NotificationManager::class)->send($this, $notification);
    }
}
