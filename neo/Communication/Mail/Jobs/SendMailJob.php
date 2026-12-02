<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Jobs;

use Neo\Communication\Mail\Mailable;
use Neo\Communication\Mail\MailManager;
use Neo\Foundation\Queue\Job;

/** Отправляет письмо из очереди (БД или брокер). Создаётся через `Mail::to(...)->queue(...)`. */
final class SendMailJob extends Job
{
    public int $tries = 3;

    /** @var int|list<int> */
    public int|array $backoff = [30, 120, 600];

    public int $timeout = 60;

    public function __construct(public Mailable $mailable) {}

    public function handle(MailManager $mail): void
    {
        $mail->send($this->mailable);
    }
}
