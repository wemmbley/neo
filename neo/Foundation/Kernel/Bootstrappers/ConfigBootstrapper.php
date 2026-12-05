<?php

declare(strict_types=1);

namespace Neo\Foundation\Kernel\Bootstrappers;

use Neo\Foundation\Config\Config;
use Neo\Foundation\Kernel\BootstrapperContract;
use Neo\Foundation\Kernel\Kernel;
use Neo\Foundation\Kernel\ProfilerDependencyResolver;

/**
 * Шаг 2. Читает `core/config/*.php` (Env уже загружен, поэтому
 * в конфигах работает env()) и кладёт Config в контейнер.
 * При `app.profiler = true` оборачивает резолвер в профилировщик.
 */
final class ConfigBootstrapper implements BootstrapperContract
{
    public function bootstrap(Kernel $kernel): void
    {
        $container = $kernel->getContainer();

        $config = new Config(Config::loadDirectory($kernel->configPath()));

        $container->instance(Config::class, $config);

        if (filter_var($config->get('profiler.enabled', $config->get('app.profiler', false)), FILTER_VALIDATE_BOOL)) {
            $container->setResolver(
                new ProfilerDependencyResolver($container->getResolver())
            );
        }
    }
}
