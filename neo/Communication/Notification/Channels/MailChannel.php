<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Channels;

use Neo\Communication\Mail\Mailable;
use Neo\Communication\Mail\MailManager;
use Neo\Communication\Notification\Notification;

/** Канал `mail`: toMail() возвращает MailMessage (или любой Mailable). */
final class MailChannel implements Channel
{
    public function __construct(private readonly MailManager $mail) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (!method_exists($notification, 'toMail')) {
            return;
        }

        $mailable = $notification->toMail($notifiable);

        if (!$mailable instanceof Mailable) {
            return;
        }

        $to = $notifiable->routeNotificationFor('mail');

        if (empty($to)) {
            return; // у получателя нет адреса
        }

        $mailable->to($to);
        $this->mail->send($mailable);
    }
}
