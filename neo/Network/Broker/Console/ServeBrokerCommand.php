<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Broker\Server\BrokerServer;
use Neo\Network\Broker\Server\WorkerSupervisor;
use Neo\Network\Broker\Storage\BrokerStorage;
use Neo\Network\Broker\Storage\MemoryBrokerStorage;
use Neo\Network\Broker\Storage\SqliteBrokerStorage;
use RuntimeException;
use Throwable;

/**
 * Сервер брокера сообщений.
 *
 *   php cli serve:broker                       брокер на 127.0.0.1:9601, хранилище sqlite
 *   php cli serve:broker --workers=2           + два встроенных воркера очереди (отдельный serve:queue не нужен)
 *   php cli serve:broker --storage=memory      без записи на диск (быстро, но не переживает перезапуск)
 *   php cli serve:broker --host=0.0.0.0 --token=СЕКРЕТ
 */
class ServeBrokerCommand extends Command
{
    protected string $signature = 'serve:broker {--host= : Адрес (BROKER_HOST)} {--port= : Порт (BROKER_PORT)} {--token= : Токен доступа (BROKER_TOKEN)} {--storage= : sqlite или memory (BROKER_STORAGE)} {--workers= : Число встроенных воркеров очереди (BROKER_WORKERS)} {--queues= : Очереди встроенных воркеров через запятую}';

    protected string $description = 'Запускает брокер сообщений: очереди, темы и встроенные воркеры';

    public function handle(): int
    {
        $config = (array) config('broker', []);

        foreach (['host', 'port', 'token'] as $key) {
            if ($this->option($key) !== null && $this->option($key) !== '') {
                $config[$key] = $this->option($key);
            }
        }

        $config['port'] = (int) ($config['port'] ?? 9601);
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $token = (string) ($config['token'] ?? '');

        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true) && $token === '') {
            $this->error('Брокер слушает не только localhost, а токена нет. Задайте BROKER_TOKEN или --token.');

            return self::FAILURE;
        }

        try {
            $storage = $this->storage($config);
        } catch (Throwable $e) {
            $this->error('Хранилище брокера недоступно: ' . $e->getMessage());

            return self::FAILURE;
        }

        $workersConfig = (array) ($config['workers'] ?? []);
        $workersOption = $this->option('workers');
        $count = ($workersOption !== null && $workersOption !== '') ? (int) $workersOption : (int) ($workersConfig['count'] ?? 0);
        $queues = (string) ($this->option('queues') ?: ($workersConfig['queues'] ?? 'default'));
        $log = fn (string $line) => $this->line('[' . date('H:i:s') . '] ' . $line);

        $supervisor = null;

        if ($count > 0) {
            if (!function_exists('proc_open')) {
                $this->error('Для встроенных воркеров нужна функция proc_open.');

                return self::FAILURE;
            }

            $command = [
                PHP_BINARY, base_path('cli'), 'serve:queue',
                '--connection=' . (string) ($workersConfig['connection'] ?? 'broker'),
                '--queue=' . $queues,
                '--sleep=' . (int) ($workersConfig['sleep'] ?? 3),
                '--max-time=' . (int) ($workersConfig['max_time'] ?? 3600),
                '--memory=' . (int) ($workersConfig['memory'] ?? 128),
            ];
            $supervisor = new WorkerSupervisor($count, $command, base_path(), $log);
        }

        $loop = new StreamLoop();
        $server = new BrokerServer($loop, $storage, $config, $log, $supervisor);

        try {
            $server->start();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, static fn () => $server->stop(), false);
            pcntl_signal(SIGTERM, static fn () => $server->stop(), false);
        }

        $this->info('Neo Broker: tcp://' . $host . ':' . $server->port() . '  (Ctrl+C для остановки)');
        $this->line('  хранилище: ' . $storage->name() . ' · встроенных воркеров: ' . $count . ($count > 0 ? ' (очереди: ' . $queues . ')' : ''));

        if ($token === '') {
            $this->warn('Токен не задан: любой локальный процесс может писать в брокер.');
        }

        $loop->run();

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $config */
    private function storage(array $config): BrokerStorage
    {
        $storage = (array) ($config['storage'] ?? []);
        $driver = (string) ($this->option('storage') ?: ($storage['driver'] ?? 'sqlite'));

        return match ($driver) {
            'memory' => new MemoryBrokerStorage(),
            'sqlite' => new SqliteBrokerStorage(
                (string) ($storage['path'] ?? base_path('app/Storage/Broker/broker.sqlite')),
                (string) ($storage['synchronous'] ?? 'NORMAL'),
            ),
            default => throw new RuntimeException("Неизвестное хранилище «{$driver}» (доступно: sqlite, memory)."),
        };
    }
}
