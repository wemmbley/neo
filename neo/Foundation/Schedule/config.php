<?php

declare(strict_types=1);

return [
    'file' => base_path('app/Console/schedule.php'),
    'timezone' => env('APP_TIMEZONE', 'UTC'),
    'lock_path' => base_path('app/Storage/Framework/schedule'),
];
