<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule\Console;

use DateTimeImmutable;
use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Schedule\ScheduleDefinitions;

/** Показывает расписание и время ближайшего запуска: `php cli schedule:list`. */
class ScheduleListCommand extends Command
{
    protected string $signature = 'schedule:list';

    protected string $description = 'Показывает все запланированные задания и ближайший запуск';

    public function __construct(private readonly ScheduleDefinitions $definitions)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $events = $this->definitions->load()->events();

        if ($events === []) {
            $this->warn('Расписание пусто. Добавьте задания в ' . (string) config('schedule.file', 'app/Console/schedule.php') . '.');

            return self::SUCCESS;
        }

        $timezone = (string) config('schedule.timezone', date_default_timezone_get());
        $now = new DateTimeImmutable();
        $rows = [];

        foreach ($events as $event) {
            $next = $event->nextRun($now, $timezone);
            $rows[] = [$event->expression(), $event->type, $event->description(), $next?->format('Y-m-d H:i T') ?? '-'];
        }

        $this->table(['Cron', 'Тип', 'Задание', 'Следующий запуск'], $rows);

        return self::SUCCESS;
    }
}
