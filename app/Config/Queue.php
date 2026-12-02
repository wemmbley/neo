<?php

declare(strict_types=1);

#
# Очереди (neo/Foundation/Queue). Демон: `php cli serve:queue`.
# Полная инструкция: docs/Specifications/Queue Specification.md.
#
return [

    #
    # Соединение по умолчанию:
    #   sync      выполнять сразу, без очереди (разработка, тесты)
    #   database  постоянная очередь в таблице jobs (нужен `php cli migrate` и демон serve:queue)
    #   broker    очередь в собственном брокере (`php cli serve:broker`)
    #
    'default' => env('QUEUE_CONNECTION', 'sync'),

    'connections' => [

        'sync' => ['driver' => 'sync'],

        'database' => [
            'driver'      => 'database',
            'connection'  => null,        # соединение БД из app/Config/Database.php (null = основное)
            'table'       => 'jobs',
            'queue'       => 'default',

            # Через сколько секунд задача зависшего воркера вернётся в очередь.
            # Должно быть больше самого долгого timeout любой задачи.
            'retry_after' => 90,
        ],

        'broker' => [
            'driver'      => 'broker',    # адрес и токен брокера: app/Config/Broker.php
            'queue'       => 'default',
        ],
    ],

    #
    # Упавшие задачи (после исчерпания попыток): `php cli queue:failed`, `queue:retry`.
    #
    'failed' => [
        'connection' => null,
        'table'      => 'failed_jobs',
    ],

    #
    # Ключ подписи задач (HMAC). Воркер выполняет только подписанное этим ключом.
    #
    'key' => env('APP_KEY'),
];
