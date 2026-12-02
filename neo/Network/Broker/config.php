<?php

declare(strict_types=1);

return [
    'host' => env('BROKER_HOST', '127.0.0.1'),
    'port' => (int) env('BROKER_PORT', 9601),
    'token' => (string) env('BROKER_TOKEN', ''),
    'storage' => ['driver' => env('BROKER_STORAGE', 'sqlite'), 'path' => base_path('app/Storage/Broker/broker.sqlite'), 'synchronous' => 'NORMAL'],
    'visibility_timeout' => 300,
    'max_frame' => 8388608,
    'max_wait' => 30,
    'workers' => ['count' => (int) env('BROKER_WORKERS', 0), 'connection' => 'broker', 'queues' => env('BROKER_WORKER_QUEUES', 'default'), 'sleep' => 3, 'max_time' => 3600, 'memory' => 128],
    'client' => ['connect_timeout' => 2.0, 'timeout' => 5.0],
];
