<?php

declare(strict_types=1);

#
# Планировщик заданий (neo/Foundation/Schedule). Запуск из cron: `php cli schedule:run` раз в минуту.
# Полная инструкция и примеры настройки CRON: docs/Specifications/Scheduler Specification.md.
#
return [

    # Файл с расписанием (возвращает функцию function (Schedule $schedule): void).
    'file' => base_path('app/Console/schedule.php'),

    # Пояс, в котором понимаются ->dailyAt('03:00') и прочее.
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    # Папка блокировок для ->withoutOverlapping().
    'lock_path' => base_path('app/Storage/Framework/schedule'),
];
