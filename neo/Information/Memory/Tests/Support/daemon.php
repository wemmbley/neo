<?php

declare(strict_types=1);

/**
 * Запуск демона Memory в отдельном процессе для тестов (без Kernel и консоли):
 *
 *   php daemon.php '<json настроек секции memory>' '<корень для относительных путей>'
 */

$root = dirname(__DIR__, 5);

require_once $root . '/neo/Foundation/Autoload/Autoload.php';

(new Neo\Foundation\Autoload\Autoload([$root . '/neo' => 'Neo']))->load();

$settings = new Neo\Information\Memory\Config\MemorySettings(json_decode($argv[1], true), $argv[2] ?? sys_get_temp_dir());
$server = new Neo\Information\Memory\Server\MemoryServer($settings, static function (string $level, string $message): void {
    fwrite(STDERR, "[{$level}] {$message}\n");
});

$server->start();
$server->run();
