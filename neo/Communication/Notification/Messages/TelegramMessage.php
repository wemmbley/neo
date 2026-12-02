<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Messages;

/**
 * Сообщение Telegram для канала `telegram`.
 *
 *   (new TelegramMessage('<b>Счёт оплачен</b>'))->html()->button('Открыть', $url)->silent();
 */
final class TelegramMessage
{
    public ?string $chatId = null;

    /** @var array<string, mixed> */
    public array $options = [];

    /** @var list<array{text: string, url: string}> */
    public array $buttons = [];

    public function __construct(public string $text = '') {}

    public function content(string $text): self
    {
        $this->text = $text;

        return $this;
    }

    /** Другой чат вместо найденного по routeNotificationForTelegram(). */
    public function to(string $chatId): self
    {
        $this->chatId = $chatId;

        return $this;
    }

    /** Текст в формате HTML (<b>, <i>, <code>, <a>); спецсимволы экранируйте сами. */
    public function html(): self
    {
        $this->options['parse_mode'] = 'HTML';

        return $this;
    }

    /** Без звукового уведомления. */
    public function silent(): self
    {
        $this->options['disable_notification'] = 'true';

        return $this;
    }

    public function button(string $text, string $url): self
    {
        $this->buttons[] = ['text' => $text, 'url' => $url];

        return $this;
    }

    /** @return array<string, mixed> */
    public function options(): array
    {
        $options = $this->options;

        if ($this->buttons !== []) {
            $options['reply_markup'] = ['inline_keyboard' => [$this->buttons]];
        }

        return $options;
    }
}
