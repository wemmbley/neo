<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local'  => [
            'driver' => 'local',
            'root' => base_path('app/Storage/Private'),
            'serve' => true,
            'throw' => false,
        ],

        'public'  => [
            'driver' => 'local',
            'root' => base_path('app/Storage/Public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'serve' => true,
            'throw' => false,
        ],

        'memory' => [
            'driver' => 'memory',
        ],
    ],

    #
    # Отдача файлов публичного диска самим приложением: GET /storage/{путь}. Работает без симлинков (Windows, хостинг без ln),
    # когда веб-сервер не отдал файл статикой. Префикс должен совпадать с путём в 'url' диска. enabled=false отключает маршрут.
    #
    'route' => [
        'enabled' => true,
        'prefix' => 'storage',
        'disk' => 'public',
    ],

    #
    # Симлинки (php cli storage:link): откуда => куда. Ссылка на публичный диск лежит в public/storage, чтобы адрес
    # APP_URL/storage/... из 'url' диска отдавался веб-сервером напрямую. На Windows создаётся junction (права админа не нужны).
    #
    'links' => [
        base_path('app/Storage/Public') => base_path('public/storage'),
        base_path('src/UI/Resources') => base_path('public/Resources'),
    ],
];