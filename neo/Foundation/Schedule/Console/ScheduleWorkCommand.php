<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule\Console;

use DateTimeImmutable;
use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Schedule\ScheduleDefinitions;
use Neo\Foundation\Schedule\ScheduleRunner;

/**
 * Планировщик без cron: процесс сам просыпается в начале каждой минуты (для разработки, Docker, Windows).
 *
 *   php cli schedule:work
 *
 * Расписание читается один раз при старте: после правки app/Console/schedule.php перезапустите команду.
 */
class ScheduleWorkCommand extends Command
{
    protected string $signature = 'schedule:work';

    protected string $description = 'Запускает планировщик в цикле, раз в минуту (замена cron)';

    private bool $stop = false;

    public function __construct(
        private readonly ScheduleDefinitions $definitions,
        private readonly ScheduleRunner $runner,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->definitions->load();

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, function (): void { $this->stop = true; }, false);
            pcntl_signal(SIGTERM, function (): void { $this->stop = true; }, false);
        }

        $this->info('Neo Scheduler: проверка каждую минуту (Ctrl+C для остановки).');
        $lastMinute = '';

        while (!$this->stop) {
            $now = new DateTimeImmutable();
            $minute = $now->format('Y-m-d H:i');

            if ($minute !== $lastMinute) {
                $lastMinute = $minute;
                $this->runner->run($now, fn (string $line) => $this->line('[' . date('H:i:s') . '] ' . $line));
            }

            usleep(500_000);
        }

        return self::SUCCESS;
    }
}
