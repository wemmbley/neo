<?php

declare(strict_types=1);

namespace Neo\Information\Media;

use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Runtime\Tasks\TaskDispatcher;
use Neo\Information\Media\Console\MediaCleanCommand;
use Neo\Information\Media\Console\MediaClearCommand;
use Neo\Information\Media\Console\MediaRegenerateCommand;
use Neo\Information\Media\Support\CascadeDelete;
use Neo\Information\Persistence\Storage\Managers\StorageManager;

/**
 * Медиабиблиотека: файлы моделей, конверсии картинок, коллекции.
 *
 * Регистрировать ПОСЛЕ StorageServiceProvider, DatabaseServiceProvider, ORMServiceProvider
 * и EventServiceProvider. Настройки: app/Config/Media.php. Таблица: `php cli migrate`.
 */
final class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'media');
        $this->loadMigrations(__DIR__ . '/Migrations');

        $this->singleton(MediaManager::class, function (): MediaManager {
            return new MediaManager(
                $this->make(StorageManager::class),
                (array) config('media', []),
                $this->has(Dispatcher::class) ? $this->make(Dispatcher::class) : null,
                fn (): ?TaskDispatcher => $this->has(TaskDispatcher::class) ? $this->make(TaskDispatcher::class) : null,
            );
        });

        $this->commands([
            MediaRegenerateCommand::class,
            MediaCleanCommand::class,
            MediaClearCommand::class,
        ]);
    }

    public function boot(): void
    {
        # Модель с файлами удалена насовсем: файлы уходят вместе с ней.
        if ($this->has(Dispatcher::class)) {
            $this->make(Dispatcher::class)->listen('orm.deleted: *', (new CascadeDelete())(...));
        }
    }
}
