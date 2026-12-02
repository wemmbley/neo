<?php

declare(strict_types=1);

use Neo\Foundation\Schedule\Schedule;

/**
 * Расписание приложения. Ничего не запускается само: раз в минуту cron вызывает `php cli schedule:run`,
 * а он выполняет те задания, чьё время наступило. Посмотреть расписание: `php cli schedule:list`.
 *
 * Настройка cron: docs/Specifications/Scheduler Specification.md.
 */
return function (Schedule $schedule): void {

    # Чистим прочитанные уведомления старше 90 дней, каждую ночь.
    $schedule->command('notifications:prune --days=90')->dailyAt('03:30')->withoutOverlapping();

    # Примеры (раскомментируйте нужное):

    # Повторять упавшие задачи очереди раз в час.
    // $schedule->command('queue:retry all')->hourly();

    # Ежедневный отчёт на почту через очередь.
    // $schedule->job(new \App\Jobs\DailyReport())->dailyAt('08:00')->weekdays();

    # Произвольный код.
    // $schedule->call(fn () => logger_cleanup())->weekly();
};
