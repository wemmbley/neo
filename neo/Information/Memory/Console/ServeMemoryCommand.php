<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Server\MemoryServer;

/**
 * Демон Memory: общее хранилище в ОЗУ для всех PHP-процессов (FPM, CLI, Swoole).
 *
 *   php cli serve:memory                       слушает транспорт из настроек (unix, в Windows tcp)
 *   php cli serve:memory --transport=tcp --host=0.0.0.0 --token=секрет
 *   php cli serve:memory --http                + административный API (мониторинг и диагностика)
 *   php cli serve:memory --engine=array        без shm (куча PHP)
 *   php cli serve:memory --no-snapshot         без записи состояния в sqlite
 *   php cli serve:memory --reset               пересоздать сегмент shm (смена размера, повреждение)
 */
class ServeMemoryCommand extends Command
{
    protected string $signature = 'serve:memory {--transport= : unix | tcp (memory.transport)} {--socket= : Путь Unix-сокета} {--host= : Адрес TCP} {--port= : Порт TCP} {--token= : Токен TCP-транспорта} {--engine= : auto | shm | array} {--size= : Размер арены, байт} {--http : Включить административный HTTP API} {--http-host= : Адрес HTTP API} {--http-port= : Порт HTTP API} {--http-token= : Токен HTTP API} {--no-snapshot : Не писать состояние в sqlite} {--reset : Пересоздать сегмент shm}';

    protected string $description = 'Запускает демон Memory: общее хранилище в ОЗУ для Memory:: и Cache::';

    public function handle(): int
    {
        $config = (array) config('cache.memory', []);

        foreach ([
            'transport' => 'transport',
            'engine' => 'engine',
            'size' => 'size',
        ] as $option => $key) {
            if ($this->option($option) !== null && $this->option($option) !== false && $this->option($option) !== '') {
                $config[$key] = $this->option($option);
            }
        }

        foreach ([
            'socket' => 'transports.unix.path',
            'host' => 'transports.tcp.host',
            'port' => 'transports.tcp.port',
            'token' => 'transports.tcp.token',
            'http-host' => 'transports.http.host',
            'http-port' => 'transports.http.port',
            'http-token' => 'transports.http.token',
        ] as $option => $path) {
            $value = $this->option($option);

            if ($value !== null && $value !== false && $value !== '') {
                $this->put($config, $path, $value);
            }
        }

        if ($this->option('http')) {
            $this->put($config, 'transports.http.enabled', true);
        }

        if ($this->option('no-snapshot')) {
            $this->put($config, 'snapshot.enabled', false);
        }

        $settings = new MemorySettings($config, base_path());
        $server = new MemoryServer(
            $settings,
            fn (string $level, string $message) => match ($level) {
                'error' => $this->error($message),
                'warn' => $this->warn($message),
                default => $this->line($message),
            },
            (bool) $this->option('reset'),
        );

        try {
            $server->start();
        } catch (MemoryException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Neo Memory: ' . $server->transport()->describe() . '  (Ctrl+C для остановки)');
        $this->line('  движок: ' . $server->table()->name() . ' · снимки: ' . ($settings->snapshotEnabled() ? $settings->snapshotPath() . ' раз в ' . $settings->snapshotInterval() . ' с' : 'выключены'));

        $server->run();

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $config */
    private function put(array &$config, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $last = array_pop($segments);
        $node = &$config;

        foreach ($segments as $segment) {
            if (!isset($node[$segment]) || !is_array($node[$segment])) {
                $node[$segment] = [];
            }

            $node = &$node[$segment];
        }

        $node[$last] = $value;
    }
}
