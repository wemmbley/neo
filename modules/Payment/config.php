<?php

declare(strict_types=1);

return [
    #
    # Драйвер по умолчанию: mono | nova | w4p | fondy | sandbox.
    # Для разработки без ФОП используйте sandbox + `php cli serve:payment-sandbox`.
    #
    'driver' => env('PAYMENT_DRIVER', 'sandbox'),

    'currency' => env('PAYMENT_CURRENCY', 'UAH'),

    # Куда вернуть покупателя после оплаты и куда провайдер шлёт уведомления.
    # Вебхук принимает сам модуль: POST {webhook_path}/{драйвер}, например /payment/webhook/mono.
    'redirect_url' => env('PAYMENT_REDIRECT_URL'),
    'webhook_url' => env('PAYMENT_WEBHOOK_URL'),
    'webhook_path' => env('PAYMENT_WEBHOOK_PATH', 'payment/webhook'),

    #
    # Песочница: локальный HTTP-сервер вместо банка.
    # Работает только при APP_DEBUG=true: на боевом окружении драйвер sandbox отказывается платить.
    #
    'sandbox' => [
        'enabled' => (bool) env('APP_DEBUG', false),
        'url' => env('PAYMENT_SANDBOX_URL', 'http://127.0.0.1:9953'),
        'host' => env('PAYMENT_FAKE_SERVER_HOST', '127.0.0.1'),
        'port' => (int) env('PAYMENT_FAKE_SERVER_PORT', 9953),
        'timeout' => (float) env('PAYMENT_TIMEOUT', 5),

        # Ключ подписи вебхуков песочницы (HMAC-SHA256). Это не секрет банка, а общий ключ сервера и приложения.
        'secret' => env('PAYMENT_SANDBOX_SECRET', 'neo-sandbox'),
    ],

    #
    # Боевые драйверы. PAYMENT_URL и PAYMENT_TOKEN читают только они, песочница их не видит.
    #
    'mono' => [
        'url' => env('PAYMENT_URL', 'https://api.monobank.ua'),
        'token' => env('PAYMENT_TOKEN'),
        'timeout' => (float) env('PAYMENT_TIMEOUT', 15),
    ],

    'nova' => ['url' => env('PAYMENT_URL'), 'token' => env('PAYMENT_TOKEN')],
    'w4p' => ['url' => env('PAYMENT_URL'), 'token' => env('PAYMENT_TOKEN')],
    'fondy' => ['url' => env('PAYMENT_URL'), 'token' => env('PAYMENT_TOKEN')],
];
