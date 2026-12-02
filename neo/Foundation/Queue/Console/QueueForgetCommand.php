<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Queue\QueueManager;

/** Удаляет одну упавшую задачу: `php cli queue:forget <id|uuid>`. */
class QueueForgetCommand extends Command
{
    protected string $signature = 'queue:forget {id : id или uuid упавшей задачи}';

    protected string $description = 'Удаляет упавшую задачу из failed_jobs';

    public function __construct(private readonly QueueManager $queues)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (!$this->queues->failed()->forget((string) $this->argument('id'))) {
            $this->error('Задача не найдена.');

            return self::FAILURE;
        }

        $this->info('Удалено.');

        return self::SUCCESS;
    }
}
