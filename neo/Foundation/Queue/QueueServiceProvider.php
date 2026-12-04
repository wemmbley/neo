<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Queue\Console\QueueClearCommand;
use Neo\Foundation\Queue\Console\QueueFailedCommand;
use Neo\Foundation\Queue\Console\QueueFlushCommand;
use Neo\Foundation\Queue\Console\QueueForgetCommand;
use Neo\Foundation\Queue\Console\QueueRetryCommand;
use Neo\Foundation\Queue\Console\ServeQueueCommand;
use Neo\Foundation\Queue\Monitor\QueueRecorder;
use Neo\Information\Persistence\Database\DatabaseManager;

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

    /**
     * Запись истории для мониторинга очередей. Слушатели вешаются только в консольном процессе:
     * события queue.* бросает воркер (`serve:queue`), HTTP-запросам приложения это ничего не стоит.
     */
    public function boot(): void
    {
        if (PHP_SAPI !== 'cli' || !filter_var(config('queue.monitor.enabled', true), FILTER_VALIDATE_BOOL)) {
            return;
        }

        (new QueueRecorder(
            $this->make(DatabaseManager::class),
            (array) config('queue.monitor', []),
        ))->listen($this->make(Dispatcher::class));
    }
}
