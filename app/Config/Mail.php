<?php

declare(strict_types=1);

#
# Почта (neo/Communication/Mail). Настройки SMTP берутся из .env (префикс MAIL_).
# Полная инструкция: docs/Specifications/Mail Specification.md.
#
return [

    #
    # Канал по умолчанию: smtp (реальная отправка), log (писать письма в app/Storage/Logs/mail.log
    # вместо отправки, удобно для разработки) или array (копить в памяти, для тестов).
    #
    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [

        'smtp' => [
            'transport'   => 'smtp',
            'host'        => env('MAIL_HOST', '127.0.0.1'),
            'port'        => (int) env('MAIL_PORT', 587),

            # tls = STARTTLS (порт 587), ssl = сразу TLS (порт 465), пусто = без шифрования (локальный Mailpit).
            'encryption'  => env('MAIL_ENCRYPTION', 'tls'),
            'username'    => env('MAIL_USERNAME'),
            'password'    => env('MAIL_PASSWORD'),
            'timeout'     => 10,

            # false только для самоподписанных сертификатов в разработке.
            'verify_peer' => true,

            # Имя в приветствии EHLO (по умолчанию имя хоста).
            'local_domain' => env('MAIL_LOCAL_DOMAIN'),
        ],

        'log'   => ['transport' => 'log', 'path' => base_path('app/Storage/Logs/mail.log')],

        'array' => ['transport' => 'array'],
    ],

    #
    # Отправитель по умолчанию, если письмо не задало from() само.
    #
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name'    => env('MAIL_FROM_NAME', env('APP_NAME', 'Neo')),
    ],

    #
    # Куда класть письма при Mail::...->queue(). connection null = QUEUE_CONNECTION.
    #
    'queue' => [
        'connection' => null,
        'queue'      => 'mail',
    ],
];
