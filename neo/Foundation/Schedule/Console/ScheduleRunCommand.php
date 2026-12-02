<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule\Console;

use DateTimeImmutable;
use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Schedule\ScheduleDefinitions;
use Neo\Foundation\Schedule\ScheduleRunner;

/**
 * Запускает задания, которые должны сработать в эту минуту. Именно эту команду вызывает cron раз в минуту:
 *
 *   * * * * * cd /var/www/app && php cli schedule:run >> /dev/null 2>&1
 */
class ScheduleRunCommand extends Command
{
    protected string $signature = 'schedule:run {--quiet-mode : Ничего не печатать, кроме ошибок}';

    protected string $description = 'Выполняет запланированные задания, срок которых наступил (вызывать из cron раз в минуту)';

    public function __construct(
        private readonly ScheduleDefinitions $definitions,
        private readonly ScheduleRunner $runner,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->definitions->load();
        $quiet = (bool) $this->option('quiet-mode');

        $executed = $this->runner->run(new DateTimeImmutable(), function (string $line) use ($quiet): void {
            if (!$quiet || str_starts_with($line, '✖')) {
                $this->line('[' . date('Y-m-d H:i:s') . '] ' . $line);
            }
        });

        if ($executed === 0 && !$quiet) {
            $this->line('[' . date('Y-m-d H:i:s') . '] Нет заданий к запуску.');
        }

        return self::SUCCESS;
    }
}
