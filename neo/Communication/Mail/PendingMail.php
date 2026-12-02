<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use DateInterval;
use DateTimeInterface;

/**
 * Цепочка `Mail::to(...)->cc(...)->send(new X)`: накапливает адресатов и передаёт письмо менеджеру.
 */
final class PendingMail
{
    private mixed $to = null;
    private mixed $cc = null;
    private mixed $bcc = null;
    private ?string $mailer = null;

    public function __construct(private readonly MailManager $manager) {}

    public function to(mixed $address): self
    {
        $this->to = $address;

        return $this;
    }

    public function cc(mixed $address): self
    {
        $this->cc = $address;

        return $this;
    }

    public function bcc(mixed $address): self
    {
        $this->bcc = $address;

        return $this;
    }

    public function mailer(string $name): self
    {
        $this->mailer = $name;

        return $this;
    }

    public function send(Mailable $mailable): void
    {
        $this->manager->send($this->fill($mailable));
    }

    /** Ставит отправку в очередь (соединение и очередь берутся из письма или настроек). */
    public function queue(Mailable $mailable): string|int
    {
        return $this->manager->queue($this->fill($mailable));
    }

    public function later(int|DateInterval|DateTimeInterface $delay, Mailable $mailable): string|int
    {
        return $this->manager->queue($this->fill($mailable)->delay($delay));
    }

    private function fill(Mailable $mailable): Mailable
    {
        $this->to !== null && $mailable->to($this->to);
        $this->cc !== null && $mailable->cc($this->cc);
        $this->bcc !== null && $mailable->bcc($this->bcc);
        $this->mailer !== null && $mailable->mailer($this->mailer);

        return $mailable;
    }
}
