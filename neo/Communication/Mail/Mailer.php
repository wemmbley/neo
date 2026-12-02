<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use Closure;
use Neo\Communication\Mail\Transport\Transport;
use Neo\Presentation\View\ViewManager;

/**
 * Один настроенный почтовый канал: транспорт + адрес «от» по умолчанию.
 * Получается через `Mail::mailer('smtp')`; обычно работаете с фасадом Mail напрямую.
 */
final class Mailer
{
    /** @param array{address?: string, name?: string}|null $from */
    public function __construct(
        public readonly string $name,
        private readonly Transport $transport,
        private readonly ViewManager $views,
        private readonly ?array $from = null,
        private readonly ?Closure $afterSend = null,
    ) {}

    public function transport(): Transport
    {
        return $this->transport;
    }

    public function send(Mailable $mailable): void
    {
        $this->deliver($mailable->toMessage($this->views));
    }

    /** Отправляет готовое Message. */
    public function deliver(Message $message): void
    {
        if ($message->from === null && !empty($this->from['address'])) {
            $message->from($this->from['address'], $this->from['name'] ?? null);
        }

        $this->transport->send($message, MimeBuilder::build($message));
        $this->afterSend && ($this->afterSend)($message);
    }

    /** `Mail::raw('Текст', fn (Message $m) => $m->to('a@b.c')->subject('Тема'))`. */
    public function raw(string $text, Closure $callback): void
    {
        $message = (new Message())->text($text);
        $callback($message);
        $this->deliver($message);
    }

    public function html(string $html, Closure $callback): void
    {
        $message = (new Message())->html($html);
        $callback($message);
        $this->deliver($message);
    }

    /**
     * Письмо из шаблона без отдельного класса.
     *
     * @param array<string, mixed> $data
     */
    public function view(string $view, array $data, Closure $callback): void
    {
        $message = (new Message())->html($this->views->render($view, $data));
        $callback($message);
        $this->deliver($message);
    }
}
