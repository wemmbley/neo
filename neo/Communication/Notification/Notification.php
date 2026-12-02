<?php

declare(strict_types=1);

namespace Neo\Communication\Notification;

/**
 * Базовый класс уведомления. Описывает, КУДА отправлять (via) и КАК выглядит в каждом канале (toXxx).
 *
 *   final class InvoicePaid extends Notification implements ShouldQueue
 *   {
 *       public function __construct(public int $invoiceId, public string $amount) {}
 *
 *       public function via(object $notifiable): array
 *       {
 *           return ['mail', 'database', 'telegram'];
 *       }
 *
 *       public function toMail(object $notifiable): MailMessage
 *       {
 *           return (new MailMessage())->subject('Счёт оплачен')->greeting('Здравствуйте!')
 *               ->line("Получен платёж {$this->amount}.")->action('Открыть счёт', url('/invoices/' . $this->invoiceId));
 *       }
 *
 *       public function toDatabase(object $notifiable): array { return ['invoice' => $this->invoiceId]; }
 *
 *       public function toTelegram(object $notifiable): TelegramMessage|string { return "Счёт #{$this->invoiceId} оплачен"; }
 *   }
 *
 *   $user->notify(new InvoicePaid(5, '1 200 ₽'));
 *   Notification::send($users, new InvoicePaid(5, '1 200 ₽'));
 *   Notification::route('mail', 'ops@example.com')->notify(new InvoicePaid(5, '1 200 ₽'));
 *
 * Встроенные каналы: mail, database, file, telegram, broker. Свои: `Notification::extend('sms', ...)`.
 * Если для канала нет метода toXxx, канал пропускается. toDatabase() по умолчанию возвращает toArray().
 */
abstract class Notification
{
    /** Идентификатор уведомления (uuid), проставляется при отправке. */
    public ?string $id = null;

    /** Для ShouldQueue: соединение, очередь и задержка. */
    public ?string $connection = null;
    public ?string $queue = null;
    public int $delay = 0;

    /**
     * Каналы доставки.
     *
     * @return list<string>
     */
    abstract public function via(object $notifiable): array;

    /**
     * Данные для БД и запасной вариант для файла/брокера.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }

    public function onConnection(?string $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    public function onQueue(?string $queue): static
    {
        $this->queue = $queue;

        return $this;
    }

    public function delay(int $seconds): static
    {
        $this->delay = max(0, $seconds);

        return $this;
    }
}
