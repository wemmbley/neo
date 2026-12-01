<?php

declare(strict_types=1);

use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\MemoryBootstrap;
use Neo\Information\Memory\MemoryManager;

/**
 * Временная папка теста (удаляется при выходе).
 */
function memory_tmp_dir(): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'neo-memory-test-' . bin2hex(random_bytes(5));
    mkdir($dir, 0777, true);

    register_shutdown_function(static function () use ($dir): void {
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($dir);
    });

    return $dir;
}

/** Умеем ли запускать демон-процесс в этом окружении. */
function memory_can_spawn(): bool
{
    return function_exists('proc_open') && function_exists('stream_socket_server');
}

/**
 * Демон в отдельном процессе + клиент к нему.
 *
 * @param array<string, mixed> $overrides настройки секции memory поверх тестовых
 * @return object{manager: MemoryManager, settings: MemorySettings, config: array<string, mixed>, dir: string, stop: Closure, kill: Closure, log: Closure}
 */
function memory_daemon(array $overrides = []): object
{
    $dir = memory_tmp_dir();
    $port = random_int(20000, 45000);

    $config = array_replace_recursive([
        'engine' => 'array',
        'size' => 16 * 1024 * 1024,
        'shm_key' => 0x5E000000 + $port,
        'transport' => 'unix',
        'transports' => [
            'unix' => ['path' => $dir . '/m.sock'],
            'tcp' => ['host' => '127.0.0.1', 'port' => $port, 'token' => ''],
            'http' => ['enabled' => false, 'host' => '127.0.0.1', 'port' => $port + 1, 'token' => ''],
        ],
        'snapshot' => ['enabled' => true, 'interval' => 1, 'path' => $dir . '/state.sqlite'],
        'cleanup' => ['interval' => 0, 'sweep_interval' => 0],
    ], $overrides);

    $settings = new MemorySettings($config, $dir);
    $manager = new MemoryManager($settings);
    $process = null;
    $pipes = [];

    $start = function () use (&$process, &$pipes, $config, $dir, $manager): void {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Support/daemon.php', json_encode($config), $dir],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', $dir . '/daemon.log', 'a']],
            $pipes,
        );

        for ($i = 0; $i < 100 && !$manager->ping(); $i++) {
            usleep(50_000);
        }
    };

    $start();

    $harness = new stdClass();
    $harness->manager = $manager;
    $harness->settings = $settings;
    $harness->config = $config;
    $harness->dir = $dir;
    $harness->start = $start;
    $harness->stop = static function () use (&$process, $manager, $config): void {
        $manager->disconnect();

        if (is_resource($process)) {
            proc_terminate($process, 15);
            proc_close($process);
        }

        $process = null;

        if (($config['engine'] ?? '') === 'shm') {
            MemoryBootstrap::destroy((int) $config['shm_key']);
        }
    };
    $harness->kill = static function () use (&$process, $manager): void {
        $manager->disconnect();

        if (is_resource($process)) {
            proc_terminate($process, 9);
            proc_close($process);
        }

        $process = null;
    };
    $harness->log = static fn (): string => (string) @file_get_contents($dir . '/daemon.log');

    return $harness;
}
