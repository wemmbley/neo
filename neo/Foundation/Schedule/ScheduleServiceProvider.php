<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Schedule\Console\ScheduleListCommand;
use Neo\Foundation\Schedule\Console\ScheduleRunCommand;
use Neo\Foundation\Schedule\Console\ScheduleWorkCommand;

/**
 * Планировщик заданий: `Schedule::command(...)->daily()`, запуск `php cli schedule:run` из cron.
 * Настройки: app/Config/Schedule.php, расписание: app/Console/schedule.php.
 */
final class ScheduleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'schedule');

        $this->singleton(Schedule::class);
        $this->singleton(ScheduleDefinitions::class, static fn (ServiceContainer $c): ScheduleDefinitions => new ScheduleDefinitions(
            $c->make(Schedule::class),
            $c,
        ));
        $this->singleton(ScheduleRunner::class, static fn (ServiceContainer $c): ScheduleRunner => new ScheduleRunner(
            $c->make(Schedule::class),
            $c,
            new Mutex((string) config('schedule.lock_path', base_path('app/Storage/Framework/schedule'))),
        ));

        $this->commands([ScheduleRunCommand::class, ScheduleListCommand::class, ScheduleWorkCommand::class]);
    }
}
