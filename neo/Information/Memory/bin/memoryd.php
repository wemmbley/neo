<?php

declare(strict_types=1);

/**
 * Самостоятельный демон Memory: запуск как отдельного сервиса (как redis-server), без ядра фреймворка.
 * На сервере нужна только папка `neo/` проекта и PHP 8.3+ с pcntl (shm-движку ещё и ffi).
 *
 *   php neo/Information/Memory/bin/memoryd.php --host=0.0.0.0 --port=9510 --token=СЕКРЕТ \
 *       --tls-cert=/etc/memoryd/cert.pem --tls-key=/etc/memoryd/key.pem --data=/var/lib/memoryd
 *
 * Параметры (или переменные окружения MEMORYD_*): --host (127.0.0.1), --port (9510), --token, --engine (auto|shm|array),
 * --size (байт, 134217728), --data (каталог снимков, ./memoryd-data), --tls-cert, --tls-key, --tls-ca (+ --tls-client-auth),
 * --http-port (админ API, выключен), --http-token, --no-snapshot, --retention-days (7), --max-items (структуры, 5000000),
 * --config=файл.json (секция memory целиком, остальные параметры её дополняют).
 */

if (PHP_SAPI !== 'cli') {
    exit('Только из консоли.');
}

$root = dirname(__DIR__, 4);

require_once $root . '/neo/Foundation/Autoload/Autoload.php';

(new Neo\Foundation\Autoload\Autoload([$root . '/neo' => 'Neo']))->load();

$options = [];

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--')) {
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, 'true');
        $options[$name] = $value;
    }
}

$opt = static fn (string $name, mixed $default = null): mixed => $options[$name] ?? getenv('MEMORYD_' . strtoupper(str_replace('-', '_', $name))) ?: $default;

$config = isset($options['config']) ? (json_decode((string) file_get_contents($options['config']), true) ?: []) : [];
$data = (string) $opt('data', getcwd() . '/memoryd-data');
@mkdir($data, 0700, true);

$tls = [];

if ($opt('tls-cert') && $opt('tls-key')) {
    $tls = [
        'enabled' => true,
        'cert' => $opt('tls-cert'),
        'key' => $opt('tls-key'),
        'cafile' => $opt('tls-ca', ''),
        'require_client_cert' => $opt('tls-client-auth', false) !== false,
    ];
}

$settings = array_replace_recursive([
    'engine' => $opt('engine', 'auto'),
    'size' => (int) $opt('size', 128 * 1024 * 1024),
    'transport' => 'tcp',
    'transports' => [
        'tcp' => ['host' => $opt('host', '127.0.0.1'), 'port' => (int) $opt('port', 9510), 'token' => (string) $opt('token', ''), 'tls' => $tls],
        'http' => ['enabled' => $opt('http-port') !== null, 'host' => $opt('http-host', '127.0.0.1'), 'port' => (int) $opt('http-port', 9511), 'token' => (string) $opt('http-token', '')],
    ],
    'snapshot' => ['enabled' => !isset($options['no-snapshot']), 'path' => $data . '/memory.sqlite'],
    'cleanup' => ['retention_days' => (int) $opt('retention-days', 7)],
    'structures' => ['max_items' => (int) $opt('max-items', 5_000_000)],
], $config);

$server = new Neo\Information\Memory\Server\MemoryServer(
    new Neo\Information\Memory\Config\MemorySettings($settings, $data),
    static function (string $level, string $message): void {
        fwrite(STDERR, date('Y-m-d H:i:s') . " [{$level}] {$message}\n");
    },
);

$server->start();
$server->run();
