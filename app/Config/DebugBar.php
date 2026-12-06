<?php

declare(strict_types=1);

return [
    #
    # Дебагбар Neo: чёрная панель внизу страницы (как в Symfony и Laravel Debugbar).
    # APP_DEBUGBAR=false (по умолчанию): ни один коллектор не работает, приложение ничего лишнего не считает.
    #
    'enabled' => filter_var(env('APP_DEBUGBAR', false), FILTER_VALIDATE_BOOL),

    #
    # Версия Neo для подсказки на логотипе.
    #
    'neo_version' => env('NEO_VERSION', '3.0'),

    #
    # Кому показывать панель. Пусто = всем (удобно локально).
    # На проде с APP_DEBUGBAR=true перечислите свои IP: DEBUGBAR_IPS=203.0.113.7,198.51.100.0/24
    #
    'allow_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEBUGBAR_IPS', ''))))),

    #
    # Адрес служебных маршрутов панели (ассеты и выдача сохранённых запросов для XHR и refresh).
    #
    'route' => '_neo/debugbar',

    #
    # Папка сохранённых запросов (от корня проекта или абсолютная) и сколько запросов хранить.
    #
    'path' => env('DEBUGBAR_PATH', 'app/Storage/Debugbar'),
    'keep' => (int) env('DEBUGBAR_KEEP', 60),

    #
    # Пути, к которым панель не подключается (маски fnmatch, без начального слэша).
    #
    'ignore' => ['Resources/*', 'favicon.ico', '_neo/debugbar*'],

    #
    # SQL: запрос дольше slow_ms помечается медленным; max_queries защищает память при циклах на тысячи запросов.
    #
    'slow_ms' => (float) env('DEBUGBAR_SLOW_MS', 50),
    'max_queries' => 1000,
    'max_view_nodes' => 3000,

    #
    # Ключи, значения которых панель прячет (запрос, заголовки, сессия, модель пользователя). Подстрока, без регистра.
    #
    'mask' => ['password', 'passwd', 'secret', 'token', 'api_key', 'apikey', 'authorization', 'csrf', 'xsrf', 'private'],
];
