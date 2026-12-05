<?php

declare(strict_types=1);

return [
    #
    # Профилировщик целиком. Тот же флаг, что и app.profiler: APP_PROFILER=true.
    # Включённый профилировщик замедляет приложение: на проде держите выключенным.
    #
    'enabled' => filter_var(env('APP_PROFILER', false), FILTER_VALIDATE_BOOL),

    #
    # Когда запускать глубокий режим (расширение xhprof) без вызова profiler()->deep() в коде:
    #   off      только вручную: profiler()->deep();
    #   armed    только для роутов, которые взвёл администратор (Админка → Мониторинг → Аналитика → Профилировщик);
    #   always   для каждого запроса (только разработка, xhprof замедляет приложение в разы).
    #
    'deep' => env('PROFILER_DEEP', 'armed'),

    #
    # Сохранять профили запросов для админки (по роутам). Хранится не больше keep запусков на роут
    # и не больше max_routes роутов. В режиме always профилируется доля sample (0.0–1.0) запросов.
    #
    'store' => filter_var(env('PROFILER_STORE', true), FILTER_VALIDATE_BOOL),
    'keep' => (int) env('PROFILER_KEEP', 20),
    'max_routes' => 200,
    'sample' => (float) env('PROFILER_SAMPLE', 1.0),

    #
    # Папка профилей (от корня проекта или абсолютная). Читается и до загрузки фреймворка (public/index.php).
    #
    'path' => env('PROFILER_PATH', 'app/Storage/Profiler'),

    #
    # Пути без профиля (маски fnmatch, без начального слэша). Запросы самой вкладки профилировщика исключены всегда.
    #
    'ignore' => ['Resources/*', 'favicon.ico'],
];
