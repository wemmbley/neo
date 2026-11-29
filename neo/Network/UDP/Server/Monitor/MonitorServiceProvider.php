<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor;

use Neo\Foundation\Config\Config;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Runtime\Lifecycle;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Foundation\Runtime\Runtime;
use Neo\Foundation\Runtime\Swoole\SwooleApi;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Network\Http\Contracts\RequestObserverContract;
use Neo\Network\UDP\Server\Monitor\Agent\RequestObserver;
use Neo\Network\UDP\Server\Monitor\Agent\UdpSender;
use Neo\Network\UDP\Server\Monitor\Console\ServeMonitorCommand;
use Throwable;

/**
 * Мониторинг ресурсов и запросов. Подключается в app/Config/App.php (providers) после DatabaseServiceProvider.
 *
 * Команда `serve:monitor` есть всегда. Отправка метрик из приложения включается настройкой monitor.enabled
 * (MONITOR_ENABLED, по умолчанию только local/testing): тогда ядро HTTP получает наблюдателя запросов,
 * на SQL и пул соединений навешиваются слушатели, а воркеры Swoole копят агрегаты и шлют их раз в секунду.
 * Выключено = ни одного дополнительного вызова на запрос.
 */
final class MonitorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(base_path('app/Config/Monitor.php'), 'monitor');
        $this->commands([ServeMonitorCommand::class]);

        /** @var Config $config */
        $config = $this->make(Config::class);

        if (!filter_var($config->get('monitor.enabled', false), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $this->singleton(UdpSender::class, static fn (): UdpSender => new UdpSender(
            (string) $config->get('monitor.udp_host', '127.0.0.1'),
            (int) $config->get('monitor.udp_port', 9505),
        ));

        $this->singleton(RequestObserver::class, static fn ($c): RequestObserver => new RequestObserver(
            $c->make(UdpSender::class),
            max(1, (int) $config->get('monitor.slow_ms', 300)) * 1000,
            (bool) $config->get('monitor.cpu', true),
        ));

        $this->bind(RequestObserverContract::class, static fn ($c): RequestObserver => $c->make(RequestObserver::class), true);
    }

    public function boot(): void
    {
        /** @var Config $config */
        $config = $this->make(Config::class);

        if (!filter_var($config->get('monitor.enabled', false), FILTER_VALIDATE_BOOL)) {
            return;
        }

        $observer = $this->make(RequestObserver::class);
        $database = $this->make(DatabaseManager::class);

        $database->listen($observer->onQuery(...));
        $database->observePoolWait($observer->onPoolWait(...));

        /** @var Lifecycle $lifecycle */
        $lifecycle = $this->make(Lifecycle::class);

        # Воркер Swoole: агрегаты раз в секунду и замер лага цикла событий. В sync-рантайме ничего не меняется:
        # там на каждый запрос уходит один пакет.
        $container = $this->make(ServiceContainer::class);

        $lifecycle->onWorkerStart(static function () use ($observer, $database, $container): void {
            $runtime = Runtime::current();
            $concurrent = $runtime->capabilities()->concurrentRequestsPerWorker();

            # Sync-процесс без цикла событий (FPM): пакет на запрос. Sync-сервер `php cli serve` кладёт свой цикл
            # в контейнер, на его таймерах тоже можно копить агрегаты.
            if (!$concurrent && !$container->has(StreamLoop::class)) {
                return;
            }

            $gauges = static function () use ($database): array {
                $pool = [0, 0, 0, 0, 0];

                foreach ($database->poolStats() as $stats) {
                    $pool[0] += $stats['total'];
                    $pool[1] += $stats['idle'];
                    $pool[2] += $stats['leased'];
                    $pool[3] += $stats['max'];
                }

                $coroutines = 0;

                try {
                    if (SwooleApi::available()) {
                        $class = SwooleApi::cls('Coroutine');
                        $coroutines = (int) ($class::stats()['coroutine_num'] ?? 0);
                    }
                } catch (Throwable) {
                    # Статистика корутин не критична.
                }

                return ['coroutines' => $coroutines, 'pool' => $pool];
            };

            if ($concurrent) {
                $observer->startAggregation($runtime, $gauges);

                return;
            }

            /** @var StreamLoop $loop */
            $loop = $container->make(StreamLoop::class);
            $observer->startAggregationOn($loop->every(...), $loop->cancel(...), $gauges, true);
        });

        $lifecycle->onWorkerExit(static function () use ($observer): void {
            $observer->stopAggregation();
        });
    }
}
