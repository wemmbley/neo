<?php

declare(strict_types=1);

#
# Брокер сообщений (neo/Network/Broker). Сервер: `php cli serve:broker`.
# Полная инструкция: docs/Specifications/Broker Specification.md.
#
return [

    'host'  => env('BROKER_HOST', '127.0.0.1'),
    'port'  => (int) env('BROKER_PORT', 9601),

    # Обязателен, если host не localhost. Клиенты (приложение, воркеры) берут его отсюда же.
    'token' => (string) env('BROKER_TOKEN', ''),

    #
    # Хранилище транспортных сообщений. Отдельный файл, не БД приложения.
    #   sqlite  на диске, сообщения переживают перезапуск брокера
    #   memory  только в памяти: быстрее, но при перезапуске всё теряется
    #
    'storage' => [
        'driver'      => env('BROKER_STORAGE', 'sqlite'),
        'path'        => base_path('app/Storage/Broker/broker.sqlite'),
        'synchronous' => 'NORMAL',   # FULL: переживает и потерю питания, но медленнее
    ],

    # Сообщение выдано, но не подтверждено за N секунд: возвращается в очередь.
    'visibility_timeout' => 300,

    # Максимальный размер одного кадра (сообщения), байт.
    'max_frame' => 8 * 1024 * 1024,

    # Сколько секунд брокер держит pop-запрос, пока очередь пуста.
    'max_wait' => 30,

    #
    # Встроенные воркеры: брокер сам запускает N процессов `serve:queue --connection=broker`
    # и перезапускает упавшие. Тогда отдельный демон очереди не нужен.
    #
    'workers' => [
        'count'      => (int) env('BROKER_WORKERS', 0),
        'connection' => 'broker',
        'queues'     => env('BROKER_WORKER_QUEUES', 'default,mail,notifications,logs'),
        'sleep'      => 3,
        'max_time'   => 3600,    # воркер перезапускается раз в час (защита от утечек памяти)
        'memory'     => 128,     # МБ
    ],

    # Таймауты клиента (приложение и воркеры), секунды.
    'client' => [
        'connect_timeout' => 2.0,
        'timeout'         => 5.0,
    ],
];
