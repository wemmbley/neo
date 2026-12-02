<?php

return [

    'default' => 'daily',

    'drivers' => [

        'single' => [
            'driver' => 'single',
            'path' => base_path('app/Storage/Logs/neo.log')
        ],

        'daily'  => [
            'driver' => 'daily',
            'path' => base_path('app/Storage/Logs/neo.log'),
            'level' => 'info'
        ],

        'all'    => [
            'driver' => 'stack',
            'drivers' => ['single', 'daily']
        ],

        # Записи уровня error и выше сообщением в Telegram (см. 'tg' в 'all' или своём стеке).
        'tg'     => [
            'driver'  => 'telegram',
            'token'   => env('LOG_TELEGRAM_TOKEN', env('TELEGRAM_BOT_TOKEN')),
            'chat_id' => env('LOG_TELEGRAM_CHAT_ID', env('TELEGRAM_CHAT_ID')),
            'app'     => env('APP_NAME', 'Neo'),
            'level'   => 'error',
        ],

        'off'    => [
            'driver' => 'disabled'
        ],

    ],

    'channels' => [

        'file'     => [
            'channel' => 'file',
            'driver' => 'daily'
        ],

        #
        # Telegram: исключения приходят сообщением в чат. Включается в .env:
        #   LOG_TELEGRAM_ENABLED=true
        #   TELEGRAM_BOT_TOKEN=123456:ABC...   (токен от @BotFather)
        #   TELEGRAM_CHAT_ID=-1001234567890    (id чата или канала; бот должен быть его участником)
        # Пока LOG_TELEGRAM_ENABLED=false, канал полностью пропускается.
        #
        'telegram' => [
            'channel'    => 'telegram',
            'enabled'    => env('LOG_TELEGRAM_ENABLED', false),
            'token'      => env('LOG_TELEGRAM_TOKEN', env('TELEGRAM_BOT_TOKEN')),
            'chat_id'    => env('LOG_TELEGRAM_CHAT_ID', env('TELEGRAM_CHAT_ID')),
            'app'        => env('APP_NAME', 'Neo'),
            'env'        => env('APP_ENV', 'production'),

            # Секунд на запрос к Telegram и сколько кадров стека добавлять (0 = без стека).
            'timeout'    => 3,
            'trace'      => 5,

            # Одинаковую ошибку (класс + файл + строка) не слать чаще, чем раз в N секунд.
            'throttle'   => (int) env('LOG_TELEGRAM_THROTTLE', 60),

            # sync: отправка в запросе. queue: через очередь/брокер, запрос не ждёт Telegram.
            'via'        => env('LOG_TELEGRAM_VIA', 'sync'),
            'connection' => null,
            'queue'      => 'logs',
        ],
    ],
];