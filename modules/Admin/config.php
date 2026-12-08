<?php

declare(strict_types=1);

return [
    #
    # Адрес админки без слэшей: /admin
    #
    'url' => env('ADMIN_URL', 'admin'),

    'title' => env('ADMIN_TITLE', 'Neo Admin'),

    #
    # Темы оформления: gutenberg (навигация как в WordPress, по умолчанию) и light (прежний вид). Выбор в верхней панели
    # запоминается за администратором. Тема по умолчанию: ADMIN_THEME. Свою тему добавьте сюда и положите шаблоны
    # в {ui}/Themes/{Код}/ (замена Menu/Toolbar, Menu/Menu, Menu/Node, Menu/Link, Style).
    #
    'theme' => env('ADMIN_THEME', 'gutenberg'),
    'themes' => [
        'gutenberg' => ['label' => 'Gutenberg', 'icon' => 'fa-solid fa-table-columns'],
        'light' => ['label' => 'Light', 'icon' => 'fa-regular fa-sun'],
    ],

    #
    # UI-директория приложения: свои поля (Fields), виджеты (Widgets) и замена любых шаблонов каркаса: Menu/Menu, Menu/Toolbar, Partials/*, Pages/*, Layout.
    # Одноимённый файл в Fields заменяет базовое поле (UI/Fields/Text.blade.php вместо admin::Fields.Text).
    #
    # Право входа в админку для не-администраторов (роль devops и т.п.). Администраторы входят по роли. Пусто — отключить.
    #
    'access_permission' => 'admin.access',

    #
    # Мониторинг сайта (демон php cli serve:monitor): пункт меню «Система → Мониторинг» и адрес /admin/monitoring
    # видны только пользователям с этим правом (прямым или через роль). Адрес и токен демона берутся из config monitor.
    #
    'monitoring' => [
        'enabled' => true,
        'permission' => 'monitoring.view',
    ],

    #
    # Плагины раздела «Мониторинг» (меню → Мониторинг). Каждый можно отключить: 'analytics' => false
    # (или ['enabled' => false]) в app/Config/Admin.php. Настройки задаются по ключу плагина и перекрывают значения по умолчанию.
    #
    #   storage     где хранить личную раскладку администратора (вкладки и виджеты): 'database' | 'cookie'
    #   permission  право на плагин ('' — достаточно доступа в админку); по умолчанию monitoring.view
    #
    # Остальные настройки описаны в классе плагина (Plugins/<Имя>/<Имя>Plugin.php). Свой плагин:
    # 'my' => ['class' => App\Admin\MyPlugin::class] (наследник Modules\Admin\Plugins\Plugin).
    #
    'plugins' => [
        'analytics' => ['enabled' => env('ADMIN_PLUGIN_ANALYTICS', true), 'storage' => 'database'],
        'performance' => ['enabled' => env('ADMIN_PLUGIN_PERFORMANCE', true), 'storage' => 'database'],
        'logs' => ['enabled' => env('ADMIN_PLUGIN_LOGS', true), 'storage' => 'database'],
        'queues' => ['enabled' => env('ADMIN_PLUGIN_QUEUES', true), 'storage' => 'database'],
    ],

    #
    'ui' => base_path('app/Admin/UI'),

    #
    # Свой комплект переводов интерфейса админки (папки Ru, En, Ua; файл Ui.php). Если папка есть, она заменяет встроенный комплект
    # целиком. Создать копию для правки: php cli admin:publish lang
    #
    'lang' => base_path('app/Admin/Lang'),

    #
    # Верхняя панель. «site» — ссылка на сайт рядом с логотипом (false — скрыть).
    # «links» (слева, после «На сайт») и «right» (справа, перед email): ['label', 'url', 'icon', 'target'].
    # Вёрстку целиком можно заменить файлом {ui}/Menu/Toolbar.blade.php.
    #
    'toolbar' => [
        'site' => ['label' => 'admin::ui.toolbar.site', 'url' => '/', 'icon' => 'fa-solid fa-arrow-up-right-from-square', 'target' => '_blank'],
        'links' => [],
        'right' => [],
    ],

    #
    # Языки интерфейса (флажок в шапке): код => название и флаг (ua, en, ru). Папки переводов: Lang/Ua, En, Ru.
    #
    'locales' => [
        'ua' => ['label' => 'Українська', 'flag' => 'ua'],
        'en' => ['label' => 'English', 'flag' => 'en'],
        'ru' => ['label' => 'Русский', 'flag' => 'ru'],
    ],

    #
    # Уведомления (колокольчик в шапке). provider — класс с методом items(Admin $admin): array
    # (элементы: id, title, text, time, url). null — список всегда пуст.
    #
    'notifications' => [
        'provider' => null,
    ],

    #
    # Боковое меню. Структуру (отсеки, списки, пункты, иконки, названия) описывает класс «class» —
    # наследник Modules\\Admin\\AdminMenu (см. README). auto — показывать ресурсы, которых нет в описании.
    # badge_class — цвет бейджа по умолчанию, dot — синий маячок у закрытого списка, где у пунктов есть бейджи
    # (на списке: ->badgeNotificate(false) отключает).
    #
    'menu' => [
        'class' => 'App\\Admin\\AdminMenu',
        'auto' => true,
        'badge_class' => 'bg-[#2d7ff9]/10 text-[#2d7ff9]',
        'dot' => ['enabled' => true, 'class' => 'bg-[#2d7ff9]', 'hide_open' => true],
    ],

    #
    # Где лежат ресурсы приложения (*Resource.php) и их пространство имён.
    #
    'path' => base_path('app/Admin'),
    'namespace' => 'App\\Admin',

    #
    # Класс дашборда (наследник Modules\Admin\Dashboard) или null — без дашборда.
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
    'models_namespaces' => ['App\\Database\\Models\\', 'App\\Models\\'],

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
