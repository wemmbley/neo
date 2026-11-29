<?php

declare(strict_types=1);

return [

    #
    # Мониторинг ресурсов и запросов: приложение шлёт метрики демону по UDP (`php cli serve:monitor`),
    # демон показывает дашборд на http://127.0.0.1:9501. Сам демон от этого флага не зависит:
    # флаг включает только отправку метрик из приложения.
    # По умолчанию включён в local и testing, на проде включайте явно (MONITOR_ENABLED=true).
    #
    'enabled' => filter_var(
        env('MONITOR_ENABLED', in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true)),
        FILTER_VALIDATE_BOOL,
    ),

    # Куда приложение шлёт пакеты и где демон их слушает. Только IP-адрес: DNS на горячем пути недопустим.
    'udp_host' => (string) env('MONITOR_UDP_HOST', '127.0.0.1'),
    'udp_port' => (int) env('MONITOR_UDP_PORT', 9505),

    # Дашборд и SSE. Вне loopback демон требует токен.
    'http_host' => (string) env('MONITOR_HTTP_HOST', '127.0.0.1'),
    'http_port' => (int) env('MONITOR_HTTP_PORT', 9501),
    'token' => (string) env('MONITOR_TOKEN', ''),

    # Запрос дольше этого порога (мс) попадает в список медленных вместе с разбивкой по фазам.
    'slow_ms' => (int) env('MONITOR_SLOW_MS', 300),

    # Замер CPU-времени каждого запроса через getrusage() (только sync-рантайм; в Swoole недоступно).
    'cpu' => filter_var(env('MONITOR_CPU', true), FILTER_VALIDATE_BOOL),

    # История в отдельном sqlite-файле (не основная БД). Пишет только демон.
    'store' => filter_var(env('MONITOR_STORE', true), FILTER_VALIDATE_BOOL),
    'store_path' => (string) env('MONITOR_STORE_PATH', 'app/Storage/Monitor/metrics.sqlite'),
    'retention_hours' => (int) env('MONITOR_RETENTION_HOURS', 24),
    'flush_seconds' => (int) env('MONITOR_FLUSH_SECONDS', 10),
];
