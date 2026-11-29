<?php

declare(strict_types=1);

return [
    #
    # Адрес админки без слэшей: /admin
    #
    'url' => env('ADMIN_URL', 'admin'),

    'title' => env('ADMIN_TITLE', 'Neo Admin'),

    #
    # Где лежат ресурсы приложения (*Resource.php) и их пространство имён.
    #
    'path' => base_path('app/Admin/Resources'),
    'namespace' => 'App\\Admin\\Resources\\',

    #
    # Класс дашборда (наследник Neo\Presentation\Admin\Dashboard) или null — без дашборда.
    #
    'dashboard' => 'App\\Admin\\Dashboards\\Dashboard',

    #
    # Гвард аутентификации (null — гвард по умолчанию) и поле логина на странице входа.
    #
    'guard' => null,
    'login_field' => 'email',

    #
    # Записей на странице списка по умолчанию.
    #
    'per_page' => 15,

    #
    # Корзина: через сколько дней мягко удалённые записи стираются навсегда
    # и с какой вероятностью [x из y] такая чистка запускается при открытии корзины.
    #
    'trash_days' => 7,
    'purge_lottery' => [2, 100],

    #
    # Где искать модель, если у ресурса не задан $model (PostResource => Post).
    #
    'models_namespaces' => ['App\\Database\\Models\\'],

    #
    # Лимитер попыток входа: попыток в минуту с одного IP.
    #
    'login_attempts' => 5,

    #
    # Диск для загружаемых файлов и папка на нём.
    #
    'disk' => 'public',
    'upload_dir' => 'admin',
];
