<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use Closure;
use InvalidArgumentException;
use Neo\Communication\Mail\Jobs\SendMailJob;
use Neo\Communication\Mail\Transport\ArrayTransport;
use Neo\Communication\Mail\Transport\LogTransport;
use Neo\Communication\Mail\Transport\SmtpTransport;
use Neo\Communication\Mail\Transport\Transport;
use Neo\Foundation\Queue\QueueManager;
use Neo\Presentation\View\ViewManager;

/**
 * Менеджер почты (фасад Mail).
 *
 *   Mail::to('a@b.c')->send(new WelcomeMail($name));
 *   Mail::to($user)->cc('boss@b.c')->queue(new ReportMail());
 *   Mail::raw('Текст', fn ($m) => $m->to('a@b.c')->subject('Тема'));
 *   Mail::mailer('log')->send(...);              // другой канал из app/Config/Mail.php
 *
 * В тестах: `Mail::fake()` подменяет доставку массивом, `Mail::sent()` возвращает отправленные письма.
 */
class MailManager
{
    /** @var array<string, Mailer> */
    private array $mailers = [];

    /** @var array<string, Closure> */
    private array $extensions = [];

    private ?ArrayTransport $fake = null;

    /**
     * @param array<string, mixed>        $config
     * @param Closure(): QueueManager     $queue  ленивый доступ к очередям
     */
    public function __construct(
        private readonly array $config,
        private readonly ViewManager $views,
        private readonly Closure $queue,
    ) {}

    public function mailer(?string $name = null): Mailer
    {
        $name ??= (string) ($this->config['default'] ?? 'log');

        return $this->mailers[$name] ??= $this->resolve($name);
    }

    public function to(mixed $address): PendingMail
    {
        return (new PendingMail($this))->to($address);
    }

    public function cc(mixed $address): PendingMail
    {
        return (new PendingMail($this))->cc($address);
    }

    public function bcc(mixed $address): PendingMail
    {
        return (new PendingMail($this))->bcc($address);
    }

    public function send(Mailable $mailable): void
    {
        $this->mailer($mailable->mailer)->send($mailable);
    }

    public function raw(string $text, Closure $callback): void
    {
        $this->mailer()->raw($text, $callback);
    }

    public function html(string $html, Closure $callback): void
    {
        $this->mailer()->html($html, $callback);
    }

    /** @param array<string, mixed> $data */
    public function view(string $view, array $data, Closure $callback): void
    {
        $this->mailer()->view($view, $data, $callback);
    }

    /**
     * Отправка через очередь. Соединение и очередь: свойства письма, затем настройки `queue` в Mail.php.
     */
    public function queue(Mailable $mailable): string|int
    {
        $settings = (array) ($this->config['queue'] ?? []);
        $job = new SendMailJob($mailable);
        $job->connection = $mailable->connection ?? ($settings['connection'] ?? null);
        $job->queue = $mailable->queue ?? ($settings['queue'] ?? 'mail');
        $job->delay = $mailable->delay;

        return ($this->queue)()->dispatch($job);
    }

    /** Свой транспорт: `Mail::extend('ses', fn (array $config) => new SesTransport($config))`. */
    public function extend(string $transport, Closure $factory): static
    {
        $this->extensions[$transport] = $factory;
        $this->mailers = [];

        return $this;
    }

    /** Все письма уходят в память вместо реальной доставки. */
    public function fake(): ArrayTransport
    {
        $this->fake = new ArrayTransport();
        $this->mailers = [];

        return $this->fake;
    }

    /** @return list<Message> письма, «отправленные» после fake() */
    public function sent(): array
    {
        return $this->fake?->messages() ?? [];
    }

    private function resolve(string $name): Mailer
    {
        $config = $this->config['mailers'][$name] ?? null;

        if (!is_array($config)) {
            throw new InvalidArgumentException("Почтовый канал [{$name}] не настроен (app/Config/Mail.php).");
        }

        $transport = $this->fake ?? $this->transport($name, $config);
        $from = (array) ($this->config['from'] ?? []);

        return new Mailer($name, $transport, $this->views, $from);
    }

    /** @param array<string, mixed> $config */
    private function transport(string $name, array $config): Transport
    {
        $type = (string) ($config['transport'] ?? '');

        if (isset($this->extensions[$type])) {
            return ($this->extensions[$type])($config);
        }

        return match ($type) {
            'smtp' => new SmtpTransport($config),
            'log' => new LogTransport((string) ($config['path'] ?? base_path('app/Storage/Logs/mail.log'))),
            'array' => new ArrayTransport(),
            default => throw new InvalidArgumentException("Транспорт почты [{$type}] не поддерживается (канал [{$name}])."),
        };
    }
}
