<?php

namespace Neo\Information\Cache\Providers;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Information\Cache\Managers\CacheManager;
use Neo\Information\Cache\Stores\MemoryStore;
use Neo\Information\Cache\Stores\RedisStore;
use Neo\Information\Cache\Transfers\CacheTransfer;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\MemoryManager;
use Neo\Information\Persistence\Storage\Managers\StorageManager;

class CacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(base_path('app/Config/Cache.php'), 'cache');

        $this->singleton(CacheManager::class, function ($c) {
            $config = new CacheTransfer(config('cache'));

            $manager = new CacheManager(
                $config,
                kernel(StorageManager::class),
            );

            # memory: демон `serve:memory`; redis: ext-redis. Настройки обоих лежат в конфиге Cache.
            $manager->extend('memory', static fn (array $store) => new MemoryStore(
                $c->make(MemoryManager::class),
                (string) $store['prefix'],
                $c->make(MemorySettings::class)->failSilently(),
            ));

            $manager->extend('redis', static fn (array $store) => new RedisStore(
                $config->redis,
                (string) $store['prefix'],
                filter_var($config->redis['fail_silently'] ?? true, FILTER_VALIDATE_BOOL),
            ));

            return $manager;
        });
    }
}