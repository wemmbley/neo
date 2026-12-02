<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Facades;

use Neo\Communication\Notification\NotificationManager;
use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;

/**
 * @method static void send(mixed $notifiables, \Neo\Communication\Notification\Notification $notification)
 * @method static void sendNow(mixed $notifiables, \Neo\Communication\Notification\Notification $notification)
 * @method static \Neo\Communication\Notification\AnonymousNotifiable route(string $channel, mixed $route)
 * @method static NotificationManager extend(string $channel, \Closure $factory)
 */
#[FacadeOf(NotificationManager::class)]
class Notification extends Facade {}
