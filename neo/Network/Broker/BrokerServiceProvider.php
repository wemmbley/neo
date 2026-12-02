<?php

declare(strict_types=1);

namespace Neo\Network\Broker;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Network\Broker\Console\BrokerStatsCommand;
use Neo\Network\Broker\Console\ServeBrokerCommand;

/**
 * Собственный брокер сообщений: `php cli serve:broker`, фасад Broker, соединение очереди `broker`.
 * Настройки: app/Config/Broker.php.
 */
final class BrokerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'broker');

        $this->singleton(BrokerManager::class, static fn (): BrokerManager => new BrokerManager((array) config('broker', [])));

        $this->commands([ServeBrokerCommand::class, BrokerStatsCommand::class]);
    }
}
