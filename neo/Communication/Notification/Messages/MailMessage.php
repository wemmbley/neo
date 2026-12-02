<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Messages;

use Neo\Communication\Mail\Mailable;

/**
 * Письмо-уведомление в стиле Laravel: приветствие, строки, кнопка, подпись.
 * Рендерится готовым шаблоном `mail::notification`; свой шаблон: ->view('emails.invoice', [...]).
 *
 *   (new MailMessage())->subject('Заказ отправлен')->greeting('Привет!')
 *       ->line('Ваш заказ в пути.')->action('Отследить', $url)->line('Спасибо!');
 */
final class MailMessage extends Mailable
{
    public string $greeting = '';
    public string $salutation = '';
    public string $level = 'primary';

    /** @var list<string> */
    public array $introLines = [];

    /** @var list<string> */
    public array $outroLines = [];

    public ?string $actionText = null;
    public ?string $actionUrl = null;

    public function build(): void
    {
        if ($this->htmlView !== null || $this->rawHtml !== null) {
            return;
        }

        $app = (string) config('app.name', 'Neo');
        $this->view('mail::notification', [
            'subject' => $this->subject,
            'appName' => $app,
            'greeting' => $this->greeting,
            'introLines' => $this->introLines,
            'outroLines' => $this->outroLines,
            'actionText' => $this->actionText,
            'actionUrl' => $this->actionUrl,
            'salutation' => $this->salutation !== '' ? $this->salutation : "С уважением, {$app}",
            'color' => match ($this->level) { 'error' => '#dc2626', 'success' => '#16a34a', default => '#2563eb' },
        ]);
    }

    public function greeting(string $greeting): self
    {
        $this->greeting = $greeting;

        return $this;
    }

    public function salutation(string $salutation): self
    {
        $this->salutation = $salutation;

        return $this;
    }

    /** Строка текста; до action() попадает над кнопкой, после — под ней. */
    public function line(string $text): static
    {
        if ($this->actionText === null) {
            $this->introLines[] = $text;
        } else {
            $this->outroLines[] = $text;
        }

        return $this;
    }

    public function action(string $text, string $url): self
    {
        $this->actionText = $text;
        $this->actionUrl = $url;

        return $this;
    }

    public function error(): self
    {
        $this->level = 'error';

        return $this;
    }

    public function success(): self
    {
        $this->level = 'success';

        return $this;
    }
}
