<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Queue\QueueManager;

/** Удаляет ВСЕ упавшие задачи: `php cli queue:flush`. */
class QueueFlushCommand extends Command
{
    protected string $signature = 'queue:flush';

    protected string $description = 'Удаляет все упавшие задачи из failed_jobs';

    public function __construct(private readonly QueueManager $queues)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Удалено упавших задач: ' . $this->queues->failed()->flush() . '.');

        return self::SUCCESS;
    }
}
