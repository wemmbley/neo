<?php

declare(strict_types=1);

return [
    'database' => ['table' => 'notifications', 'connection' => null],
    'file' => ['path' => base_path('app/Storage/Logs/notifications.log')],
    'broker' => ['topic_prefix' => 'notifications.'],
    'queue' => ['connection' => null, 'queue' => 'notifications'],
];
