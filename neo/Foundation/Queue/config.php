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

    'key' => env('APP_KEY'),
];
