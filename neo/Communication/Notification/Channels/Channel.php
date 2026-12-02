<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Channels;

use Neo\Communication\Notification\Notification;

/** Канал доставки уведомлений. Свой канал: реализуйте send() и зарегистрируйте `Notification::extend()`. */
interface Channel
{
    public function send(object $notifiable, Notification $notification): void;
}
