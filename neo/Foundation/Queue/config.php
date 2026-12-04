<?php

declare(strict_types=1);

/**
 * Значения по умолчанию для очередей. Приложение переопределяет их в app/Config/Queue.php
 * (ключ верхнего уровня заменяется целиком, поэтому там описывайте connections полностью).
 */
return [
    'default' => env('QUEUE_CONNECTION', 'sync'),

    'connections' => [
        'sync' => ['driver' => 'sync'],
        'database' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90],
    ],

    'failed' => ['table' => 'failed_jobs'],

    #
    # Мониторинг очередей (Admin → Мониторинг → Очереди): воркер пишет историю и сердцебиение в БД.
    # Одна запись на попытку задачи. Выключите, если очередь крутит тысячи задач в секунду.
    #
    'monitor' => [
        'enabled' => filter_var(env('QUEUE_MONITOR', true), FILTER_VALIDATE_BOOL),
        'retention_hours' => (int) env('QUEUE_MONITOR_RETENTION_HOURS', 72),
        'connection' => null,
    ],

    'key' => env('APP_KEY'),
];
