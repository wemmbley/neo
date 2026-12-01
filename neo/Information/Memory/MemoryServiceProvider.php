<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Information\Cache\Managers\CacheManager;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Console\MemoryFlushCommand;
use Neo\Information\Memory\Console\MemoryPruneCommand;
use Neo\Information\Memory\Console\MemoryStatusCommand;
use Neo\Information\Memory\Console\ServeMemoryCommand;
use Neo\Information\Memory\Ram\Ram;

/**
 * Memory: фасад `Memory::`, демон `serve:memory` и перенос кэша Neo в ОЗУ.
 * Подключается в app/Config/App.php (providers) после CacheServiceProvider.
 *
 * Настройки лежат в app/Config/Cache.php (секции `memory` и `redis`).
 * Сторы `memory` и `redis` для Cache:: регистрирует CacheServiceProvider.
 *
 * Когда CACHE_ENABLED=true, а стор по умолчанию memory или redis, включается {@see Ram}:
 * View, Route и Kernel начинают хранить скомпилированные данные в ОЗУ. Иначе ни одного лишнего вызова.
 */
final class MemoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->singleton(MemorySettings::class, static fn (): MemorySettings => new MemorySettings(
            (array) config('cache.memory', []),
            base_path(),
        ));

        $this->singleton(MemoryManager::class, static fn ($c): MemoryManager => new MemoryManager(
            $c->make(MemorySettings::class),
        ));

        $this->commands([
            ServeMemoryCommand::class,
            MemoryStatusCommand::class,
            MemoryFlushCommand::class,
            MemoryPruneCommand::class,
        ]);
    }

    public function boot(): void
    {
        $default = (string) config('cache.default', 'file');
        $driver = (string) config("cache.stores.{$default}.driver", '');

        if (!filter_var(config('cache.enabled', false), FILTER_VALIDATE_BOOL) || !in_array($driver, ['memory', 'redis'], true)) {
            return;
        }

        $container = $this->container();

        Ram::activate(static fn () => $container->make(CacheManager::class)->ramStore());
    }
}
