<?php

declare(strict_types=1);

return [
    'driver' => env('PAYMENT_DRIVER', 'sandbox'),
    'currency' => env('PAYMENT_CURRENCY', 'UAH'),
    'redirect_url' => env('PAYMENT_REDIRECT_URL'),
    'webhook_url' => env('PAYMENT_WEBHOOK_URL'),

    'sandbox' => [
        'url' => env('PAYMENT_SANDBOX_URL', 'http://127.0.0.1:9953'),
        'host' => env('PAYMENT_FAKE_SERVER_HOST', '127.0.0.1'),
        'port' => (int) env('PAYMENT_FAKE_SERVER_PORT', 9953),
        'timeout' => (float) env('PAYMENT_TIMEOUT', 5),
    ],

    'mono' => [
        'url' => env('PAYMENT_URL', 'https://api.monobank.ua'),
        'token' => env('PAYMENT_TOKEN'),
        'timeout' => (float) env('PAYMENT_TIMEOUT', 15),
    ],

    'nova' => ['url' => env('PAYMENT_URL'), 'token' => env('PAYMENT_TOKEN')],
    'w4p' => ['url' => env('PAYMENT_URL'), 'token' => env('PAYMENT_TOKEN')],
    'fondy' => ['url' => env('PAYMENT_URL'), 'token' => env('PAYMENT_TOKEN')],
];
