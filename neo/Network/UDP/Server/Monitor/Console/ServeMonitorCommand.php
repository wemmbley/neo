<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\UDP\Server\Monitor\Daemon\MetricStore;
use Neo\Network\UDP\Server\Monitor\Daemon\MonitorDaemon;
use Neo\Network\UDP\Server\Monitor\System\ProbeFactory;
use RuntimeException;

/**
 * Демон мониторинга: принимает метрики приложения по UDP и показывает дашборд (HTTP + SSE).
 *
 *   php cli serve:monitor                      дашборд на http://127.0.0.1:9501
 *   php cli serve:monitor --http-port=9600 --udp-port=9606
 *   php cli serve:monitor --no-store           без записи истории в sqlite
 *
 * Работает в отдельном процессе рядом с `serve` / `serve:swoole` / FPM и не нагружает приложение:
 * системные метрики (CPU, ОЗУ, процессы) читает только он.
 */
class ServeMonitorCommand extends Command
{
    protected string $signature = 'serve:monitor {--host= : Адрес дашборда (по умолчанию MONITOR_HTTP_HOST)} {--port= : Порт дашборда (MONITOR_HTTP_PORT)} {--udp-host= : Адрес UDP-приёма (MONITOR_UDP_HOST)} {--udp-port= : Порт UDP-приёма (MONITOR_UDP_PORT)} {--token= : Токен доступа (MONITOR_TOKEN)} {--no-store : Не писать историю в sqlite}';

    protected string $description = 'Запускает демон мониторинга: UDP-приём метрик и дашборд с SSE';

    public function handle(): int
    {
        $config = [
            'udp_host' => (string) ($this->option('udp-host') ?: config('monitor.udp_host', '127.0.0.1')),
            'udp_port' => (int) ($this->option('udp-port') ?: config('monitor.udp_port', 9505)),
            'http_host' => (string) ($this->option('host') ?: config('monitor.http_host', '127.0.0.1')),
            'http_port' => (int) ($this->option('port') ?: config('monitor.http_port', 9501)),
            'token' => (string) ($this->option('token') ?: config('monitor.token', '')),
            'flush_seconds' => (int) config('monitor.flush_seconds', 10),
        ];

        $loopback = in_array($config['http_host'], ['127.0.0.1', 'localhost', '::1'], true);

        if (!$loopback && $config['token'] === '') {
            $this->error('Дашборд доступен не только с этой машины, а токена нет. Задайте MONITOR_TOKEN или --token (дашборд показывает маршруты и SQL приложения).');

            return self::FAILURE;
        }

        $os = (string) config('app.os', PHP_OS_FAMILY === 'Windows' ? 'win' : 'unix');
        $probe = ProbeFactory::make($os);

        $store = null;

        if (!$this->option('no-store') && filter_var(config('monitor.store', true), FILTER_VALIDATE_BOOL)) {
            $path = (string) config('monitor.store_path', 'app/Storage/Monitor/metrics.sqlite');
            $absolute = preg_match('#^([a-zA-Z]:[\\\\/]|/)#', $path) === 1 ? $path : base_path($path);
            $store = new MetricStore($absolute, (int) config('monitor.retention_hours', 24));

            if (!$store->available()) {
                $this->warn('История недоступна (' . $store->lastError() . '): работаю только в реальном времени.');
                $store = null;
            }
        }

        $loop = new StreamLoop();
        $daemon = new MonitorDaemon($loop, $config, $probe, $store, fn (string $line) => $this->line($line));

        try {
            $daemon->start();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, static fn () => $daemon->stop(), false);
            pcntl_signal(SIGTERM, static fn () => $daemon->stop(), false);
        }

        $url = 'http://' . (str_contains($config['http_host'], ':') ? '[' . $config['http_host'] . ']' : $config['http_host']) . ':' . $daemon->httpPort();
        $this->info('Neo Monitor: ' . $url . ($config['token'] !== '' ? '/?token=' . $config['token'] : '') . '  (Ctrl+C для остановки)');
        $this->line('  UDP-приём: ' . $config['udp_host'] . ':' . $daemon->udpPort() . ' · системные метрики: ' . $probe->name() . ' · история: ' . ($store?->path() ?? 'выключена'));

        if (!filter_var(config('monitor.enabled', false), FILTER_VALIDATE_BOOL)) {
            $this->warn('MONITOR_ENABLED=false: приложение метрик не отправляет, пока вы не включите его.');
        }

        $loop->run();

        return self::SUCCESS;
    }
}
