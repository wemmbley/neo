<?php

declare(strict_types=1);

return [
    'token' => env('TELEGRAM_BOT_TOKEN'),
    'chat_id' => env('TELEGRAM_CHAT_ID'),
    'timeout' => 5,
    'api_url' => 'https://api.telegram.org',
];
