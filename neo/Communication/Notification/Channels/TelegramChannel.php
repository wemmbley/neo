<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Channels;

use Neo\Communication\Notification\Messages\TelegramMessage;
use Neo\Communication\Notification\Notification;
use Neo\Communication\Telegram\TelegramClient;

/**
 * Канал `telegram`: toTelegram() возвращает строку или TelegramMessage.
 * Чат: ->to() сообщения, иначе routeNotificationForTelegram() получателя, иначе TELEGRAM_CHAT_ID.
 */
final class TelegramChannel implements Channel
{
    /** @param array<string, mixed> $config настройки telegram (TELEGRAM_BOT_TOKEN, TELEGRAM_CHAT_ID) */
    public function __construct(private readonly array $config) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (!method_exists($notification, 'toTelegram')) {
            return;
        }

        $message = $notification->toTelegram($notifiable);
        $message = is_string($message) ? new TelegramMessage($message) : $message;

        if (!$message instanceof TelegramMessage || $message->text === '') {
            return;
        }

        $chat = $message->chatId ?? $notifiable->routeNotificationFor('telegram') ?? ($this->config['chat_id'] ?? null);

        TelegramClient::fromConfig($this->config)->sendMessage($message->text, $chat === null ? null : (string) $chat, $message->options());
    }
}
