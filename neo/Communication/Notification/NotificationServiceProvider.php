<?php

declare(strict_types=1);

namespace Neo\Communication\Notification;

use Neo\Communication\Notification\Console\NotificationsPruneCommand;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;

/**
 * Уведомления: mail, database, file, telegram, broker. Настройки по умолчанию: config.php рядом
 * Переопределение: app/Config/Notifications.php и app/Config/Telegram.php (Telegram общий для канала, лога и уведомлений).
 */
final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'notifications');
        $this->loadConfig(__DIR__ . '/../Telegram/config.php', 'telegram');
        $this->loadMigrations(__DIR__ . '/Migrations');

        $this->singleton(NotificationManager::class, static fn (ServiceContainer $c): NotificationManager => new NotificationManager(
            (array) config('notifications', []),
            $c,
        ));

        $this->commands([NotificationsPruneCommand::class]);
    }
}
