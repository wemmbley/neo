<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

use Closure;
use DateTimeImmutable;
use Neo\Foundation\Queue\Job;

/**
 * Расписание приложения (фасад Schedule). Описывается в app/Console/schedule.php:
 *
 *   return function (Schedule $schedule): void {
 *       $schedule->command('notifications:prune --days=60')->dailyAt('03:00')->withoutOverlapping();
 *       $schedule->job(new BuildReport())->hourly();            // задача уйдёт в очередь
 *       $schedule->call(fn () => Cache::flush())->weekly();
 *       $schedule->exec('df -h > /tmp/disk.txt')->daily();
 *   };
 *
 * Сам по себе планировщик ничего не запускает: раз в минуту его должен вызывать cron
 * (`php cli schedule:run`), см. docs/Specifications/Scheduler Specification.md.
 */
class Schedule
{
    /** @var list<Event> */
    private array $events = [];

    /** Консольная команда приложения: `command('queue:retry all')`, `command('mail:report', ['--days=7'])`. */
    public function command(string $command, array $arguments = []): Event
    {
        $line = trim($command . ' ' . implode(' ', array_map(static fn (string $a): string => preg_match('/^[\w:=.,@\/-]+$/u', $a) === 1 ? $a : escapeshellarg($a), $arguments)));

        return $this->add(new Event(Event::COMMAND, $line));
    }

    /** Замыкание или callable, выполняется в процессе `schedule:run`. */
    public function call(callable $callback, array $parameters = []): Event
    {
        return $this->add(new Event(Event::CALLBACK, Closure::fromCallable($callback), ['parameters' => $parameters]));
    }

    /** Отправляет задачу в очередь (соединение и очередь можно переопределить). */
    public function job(Job|string $job, ?string $queue = null, ?string $connection = null): Event
    {
        return $this->add(new Event(Event::JOB, $job, ['queue' => $queue, 'connection' => $connection]));
    }

    /** Произвольная команда оболочки ОС. */
    public function exec(string $command): Event
    {
        return $this->add(new Event(Event::EXEC, $command));
    }

    /** @return list<Event> */
    public function events(): array
    {
        return $this->events;
    }

    /**
     * @return list<Event>
     */
    public function dueEvents(DateTimeImmutable $now, string $environment, string $timezone): array
    {
        return array_values(array_filter(
            $this->events,
            static fn (Event $event): bool => $event->isDue($now, $environment, $timezone),
        ));
    }

    private function add(Event $event): Event
    {
        return $this->events[] = $event;
    }
}
