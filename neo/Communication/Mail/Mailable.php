<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use DateInterval;
use DateTimeInterface;
use Neo\Foundation\Queue\QueueManager;
use Neo\Presentation\View\ViewManager;
use ReflectionObject;
use ReflectionProperty;

/**
 * Класс письма (аналог Laravel Mailable). Шаблон рендерится встроенным шаблонизатором View.
 *
 *   final class WelcomeMail extends Mailable
 *   {
 *       public function __construct(public string $name, public string $url) {}   // public-свойства уходят в шаблон сами
 *
 *       public function build(): void
 *       {
 *           $this->subject('Добро пожаловать')
 *                ->view('emails.welcome')            // src/UI/Views/emails/welcome.blade.php
 *                ->attach(base_path('app/Storage/Private/terms.pdf'));
 *       }
 *   }
 *
 *   Mail::to($user)->send(new WelcomeMail('Анна', $url));
 *   Mail::to($user)->queue(new WelcomeMail('Анна', $url));     // через очередь (или брокер)
 *
 * Queued-письмо сериализуется: храните в свойствах скаляры и массивы, а не модели и соединения.
 */
abstract class Mailable
{
    /** @var list<Address> */
    public array $to = [];
    /** @var list<Address> */
    public array $cc = [];
    /** @var list<Address> */
    public array $bcc = [];
    /** @var list<Address> */
    public array $replyTo = [];

    public ?Address $from = null;

    public string $subject = '';

    public ?string $mailer = null;

    /** Соединение и очередь для ->queue(). */
    public ?string $connection = null;
    public ?string $queue = null;
    public int $delay = 0;

    protected ?string $htmlView = null;
    protected ?string $textView = null;
    protected ?string $rawHtml = null;
    protected ?string $rawText = null;

    /** @var array<string, mixed> */
    protected array $viewData = [];

    /** @var list<array{path: ?string, data: ?string, name: string, mime: string}> */
    protected array $files = [];

    /** @var array<string, string> */
    protected array $extraHeaders = [];

    /** Здесь описывается письмо: subject(), view(), attach()... */
    abstract public function build(): void;

    public function from(mixed $address, ?string $name = null): static
    {
        $this->from = Address::list($address, $name)[0] ?? null;

        return $this;
    }

    public function to(mixed $address, ?string $name = null): static
    {
        array_push($this->to, ...Address::list($address, $name));

        return $this;
    }

    public function cc(mixed $address, ?string $name = null): static
    {
        array_push($this->cc, ...Address::list($address, $name));

        return $this;
    }

    public function bcc(mixed $address, ?string $name = null): static
    {
        array_push($this->bcc, ...Address::list($address, $name));

        return $this;
    }

    public function replyTo(mixed $address, ?string $name = null): static
    {
        array_push($this->replyTo, ...Address::list($address, $name));

        return $this;
    }

    public function subject(string $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    /** HTML-шаблон: `emails.welcome` или `namespace::path`. */
    public function view(string $view, array $data = []): static
    {
        $this->htmlView = $view;

        return $this->with($data);
    }

    /** Текстовая версия (иначе она строится из HTML автоматически). */
    public function text(string $view, array $data = []): static
    {
        $this->textView = $view;

        return $this->with($data);
    }

    public function html(string $html): static
    {
        $this->rawHtml = $html;

        return $this;
    }

    public function line(string $text): static
    {
        $this->rawText = $text;

        return $this;
    }

    /** @param string|array<string, mixed> $key */
    public function with(string|array $key, mixed $value = null): static
    {
        $this->viewData = is_array($key) ? [...$this->viewData, ...$key] : [...$this->viewData, $key => $value];

        return $this;
    }

    public function attach(string $path, ?string $name = null, ?string $mime = null): static
    {
        $this->files[] = ['path' => $path, 'data' => null, 'name' => $name ?? basename($path), 'mime' => $mime ?? (mime_content_type($path) ?: 'application/octet-stream')];

        return $this;
    }

    public function attachData(string $data, string $name, string $mime = 'application/octet-stream'): static
    {
        $this->files[] = ['path' => null, 'data' => $data, 'name' => $name, 'mime' => $mime];

        return $this;
    }

    public function header(string $name, string $value): static
    {
        $this->extraHeaders[$name] = $value;

        return $this;
    }

    public function mailer(string $name): static
    {
        $this->mailer = $name;

        return $this;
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

    public function delay(int|DateInterval|DateTimeInterface $delay): static
    {
        $this->delay = QueueManager::seconds($delay);

        return $this;
    }

    /** HTML письма для превью в браузере или тестах. */
    public function render(ViewManager $views): string
    {
        $this->build();

        return $this->renderHtml($views) ?? '';
    }

    /** Собирает готовое Message: вызывает build(), рендерит шаблоны. */
    public function toMessage(ViewManager $views): Message
    {
        $this->build();

        $message = new Message();
        $message->from = $this->from;
        $message->to = $this->to;
        $message->cc = $this->cc;
        $message->bcc = $this->bcc;
        $message->replyTo = $this->replyTo;
        $message->subject($this->subject);
        $message->attachments = $this->files;

        foreach ($this->extraHeaders as $name => $value) {
            $message->header($name, $value);
        }

        $html = $this->renderHtml($views);
        $html !== null && $message->html($html);

        $text = $this->rawText ?? ($this->textView !== null ? $views->render($this->textView, $this->data()) : null);
        $text !== null && $message->text($text);

        if ($html === null && $text === null) {
            $message->text('');
        }

        return $message;
    }

    private function renderHtml(ViewManager $views): ?string
    {
        if ($this->rawHtml !== null) {
            return $this->rawHtml;
        }

        return $this->htmlView !== null ? $views->render($this->htmlView, $this->data()) : null;
    }

    /**
     * Данные шаблона: явные with()/view() плюс public-свойства самого письма (как в Laravel).
     *
     * @return array<string, mixed>
     */
    private function data(): array
    {
        $data = [];

        foreach ((new ReflectionObject($this))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getDeclaringClass()->getName() === self::class || $property->isStatic() || !$property->isInitialized($this)) {
                continue;
            }

            $data[$property->getName()] = $property->getValue($this);
        }

        return [...$data, ...$this->viewData];
    }
}
