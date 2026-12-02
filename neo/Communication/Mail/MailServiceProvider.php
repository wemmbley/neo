<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use Neo\Communication\Mail\Console\MailTestCommand;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Queue\QueueManager;
use Neo\Presentation\View\ViewManager;

/**
 * Почта: фасад Mail, Mailable, SMTP. Настройки: app/Config/Mail.php (значения из .env, префикс MAIL_).
 *
 * Регистрирует пространство имён шаблонов `mail::` (готовые письма `mail::notification`, `mail::message`).
 */
final class MailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'mail');
        $this->loadViews(__DIR__ . '/Views', 'mail');

        # ViewManager читает namespaces лениво, поэтому добавить сюда `mail` можно прямо сейчас.
        config()->set('view.namespaces.mail', __DIR__ . '/Views');

        $this->singleton(MailManager::class, static fn (ServiceContainer $c): MailManager => new MailManager(
            (array) config('mail', []),
            $c->make(ViewManager::class),
            static fn (): QueueManager => $c->make(QueueManager::class),
        ));

        $this->commands([MailTestCommand::class]);
    }
}
