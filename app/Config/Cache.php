<?php

return [
    #
    # Кэш Neo. Хранилище по умолчанию: file | array | memory | redis.
    #
    #   CACHE_ENABLED=true   включает кэш Neo; вместе со стором memory или redis переносит
    #                        в ОЗУ скомпилированные Blade (View), маршруты (Route) и зависимости (Kernel).
    #   CACHE_STORE=memory   Cache:: работает через демона `php cli serve:memory`.
    #   CACHE_STORE=redis    Cache:: работает через Redis (расширение ext-redis, секция `redis` ниже).
    #
    'enabled' => filter_var(env('CACHE_ENABLED', false), FILTER_VALIDATE_BOOL),

    'default' => env('CACHE_STORE', 'file'),

    'prefix'  => 'neo',

    'stores'  => [

        'array' => [
            'driver' => 'array'
        ],

        'file'  => [
            'driver' => 'file',
            'disk' => 'local',
            'directory' => 'cache'
        ],

        'memory' => [
            'driver' => 'memory',
        ],

        'redis' => [
            'driver' => 'redis',
        ],

    ],

    #
    # Демон Memory (`php cli serve:memory`). Им пользуются фасад Memory:: и стор `memory`.
    # Все пути относительны корню проекта.
    #
    'memory' => [
        # Движок арены: auto (shm через FFI, иначе массив PHP) | shm | array.
        # shm: данные вне кучи PHP (не упираются в memory_limit) и переживают перезапуск демона.
        'engine' => env('MEMORY_ENGINE', 'auto'),

        # Размер арены в байтах (для shm это размер сегмента System V; изменить можно с `serve:memory --reset`).
        'size' => (int) env('MEMORY_SIZE', 128 * 1024 * 1024),

        # Ключ сегмента shm. null: вычисляется из пути проекта, чтобы разные проекты не пересекались.
        'shm_key' => env('MEMORY_SHM_KEY'),

        # Читать из shm напрямую, минуя сокет: ~1 мкс вместо ~50 (нужен демон на этой же машине).
        # auto: включено на x86/x64, на ARM выключено; true/false: принудительно.
        # Для PHP-FPM нужен ffi.enable=true в php.ini (при `preload` чтение молча идёт через сокет).
        'direct_read' => env('MEMORY_DIRECT_READ', 'auto'),

        # Максимальный размер одного значения, байт.
        'max_value' => (int) env('MEMORY_MAX_VALUE', 16 * 1024 * 1024),

        # Транспортный адаптер клиентов: auto | unix | tcp. auto: unix, а в Windows tcp.
        'transport' => env('MEMORY_TRANSPORT', 'auto'),

        # Таймаут клиента, секунды.
        'timeout' => (float) env('MEMORY_TIMEOUT', 1.0),

        # true: если демон лёг, Cache:: не бросает исключение (чтение — промах, запись — false).
        'fail_silently' => filter_var(env('MEMORY_FAIL_SILENTLY', true), FILTER_VALIDATE_BOOL),

        # Распределённый режим: демоны на отдельных серверах. Клиент делит ключи между узлами консистентным
        # хешированием. Строка «host:port,host:port» (токен и TLS берутся из transports.tcp) либо список массивов
        # [['host' => .., 'port' => .., 'token' => .., 'tls' => [..], 'weight' => 2], ['transport' => 'unix', 'path' => ..]].
        # Пусто: один демон из `transport`. Связанные ключи держите на одном узле тегом: {user:7}:profile, {user:7}:cart.
        'nodes' => env('MEMORY_NODES', ''),

        # Структуры (хеши, множества, sorted set) живут в куче демона; ограничение на число элементов суммарно.
        'structures' => [
            'max_items' => (int) env('MEMORY_STRUCTURES_MAX_ITEMS', 5_000_000),
        ],

        'transports' => [
            # Основной локальный транспорт Sync-FPM. Доступ — правами на файл сокета.
            'unix' => [
                'path' => env('MEMORY_SOCKET', 'app/Storage/Memory/memory.sock'),
            ],

            # Удалённое подключение и распределённая инфраструктура. Вне loopback токен обязателен.
            'tcp' => [
                'host' => env('MEMORY_TCP_HOST', '127.0.0.1'),
                'port' => (int) env('MEMORY_TCP_PORT', 9510),
                'token' => env('MEMORY_TOKEN', ''),
                # Шифрование канала (tls://). Для связи между машинами включайте обязательно: иначе токен и данные
                # идут открытым текстом. cert/key: сертификат демона; cafile + peer_name: проверка на стороне клиента;
                # verify=false: не проверять сертификат (только для теста); require_client_cert: взаимная проверка.
                'tls' => [
                    'enabled' => filter_var(env('MEMORY_TLS', false), FILTER_VALIDATE_BOOL),
                    'cert' => env('MEMORY_TLS_CERT', ''),
                    'key' => env('MEMORY_TLS_KEY', ''),
                    'cafile' => env('MEMORY_TLS_CA', ''),
                    'peer_name' => env('MEMORY_TLS_PEER_NAME', ''),
                    'verify' => filter_var(env('MEMORY_TLS_VERIFY', true), FILTER_VALIDATE_BOOL),
                ],
            ],

            # Административный API: мониторинг и диагностика (/health, /stats, /metrics, /keys, /entry, /log ...).
            'http' => [
                'enabled' => filter_var(env('MEMORY_HTTP', false), FILTER_VALIDATE_BOOL),
                'host' => env('MEMORY_HTTP_HOST', '127.0.0.1'),
                'port' => (int) env('MEMORY_HTTP_PORT', 9511),
                'token' => env('MEMORY_HTTP_TOKEN', ''),
            ],
        ],

        # Состояние и журнал демона в локальном .sqlite (на случай аварии сервера).
        'snapshot' => [
            'enabled' => filter_var(env('MEMORY_SNAPSHOT', true), FILTER_VALIDATE_BOOL),
            # Как часто писать изменения, секунды. 0 — отключить снимки.
            'interval' => (int) env('MEMORY_SNAPSHOT_INTERVAL', 60),
            'path' => env('MEMORY_SNAPSHOT_PATH', 'app/Storage/Memory/memory.sqlite'),
            # Поднимать состояние из снимка при старте, если арена пуста.
            'restore' => true,
            # Вести журнал событий демона в sqlite.
            'log' => true,
        ],

        # Очистка. Записи старше retention_days удаляются из sqlite: демоном по таймеру
        # или по CRON командой `php cli memory:prune`.
        'cleanup' => [
            'retention_days' => (int) env('MEMORY_RETENTION_DAYS', 7),
            # Как часто демон чистит sqlite сам, секунды. 0 — только по CRON.
            'interval' => (int) env('MEMORY_CLEANUP_INTERVAL', 3600),
            # Как часто выметать просроченные ключи из арены, секунды. 0 — только при чтении.
            'sweep_interval' => 30,
        ],
    ],

    #
    # Redis (CACHE_STORE=redis). Нужно расширение ext-redis и Redis 6.0+.
    #
    'redis' => [
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'port' => (int) env('REDIS_PORT', 6379),
        # Вместо host/port: путь к unix-сокету Redis.
        'path' => env('REDIS_PATH', ''),
        # tcp | tls
        'scheme' => env('REDIS_SCHEME', 'tcp'),
        'username' => env('REDIS_USERNAME', ''),
        'password' => env('REDIS_PASSWORD', ''),
        'database' => (int) env('REDIS_DB', 0),
        'timeout' => (float) env('REDIS_TIMEOUT', 1.0),
        'read_timeout' => (float) env('REDIS_READ_TIMEOUT', 1.0),
        'persistent' => filter_var(env('REDIS_PERSISTENT', false), FILTER_VALIDATE_BOOL),
        'fail_silently' => filter_var(env('REDIS_FAIL_SILENTLY', true), FILTER_VALIDATE_BOOL),
    ],
];
