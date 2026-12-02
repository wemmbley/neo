<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Queue\Console\QueueClearCommand;
use Neo\Foundation\Queue\Console\QueueFailedCommand;
use Neo\Foundation\Queue\Console\QueueFlushCommand;
use Neo\Foundation\Queue\Console\QueueForgetCommand;
use Neo\Foundation\Queue\Console\QueueRetryCommand;
use Neo\Foundation\Queue\Console\ServeQueueCommand;

/**
 * Очереди задач: `Job::dispatch()`, `Queue::push()`, демон `php cli serve:queue`.
 *
 * Регистрировать ПОСЛЕ DatabaseServiceProvider и BrokerServiceProvider.
 * Настройки: app/Config/Queue.php. Таблицы jobs и failed_jobs: `php cli migrate`.
 */
final class QueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'queue');
        $this->loadMigrations(__DIR__ . '/Migrations');

        $this->singleton(QueueManager::class, static fn (ServiceContainer $c): QueueManager => new QueueManager(
            (array) config('queue', []),
            $c,
        ));

        $this->commands([
            ServeQueueCommand::class,
            QueueFailedCommand::class,
            QueueRetryCommand::class,
            QueueForgetCommand::class,
            QueueFlushCommand::class,
            QueueClearCommand::class,
        ]);
    }
}
