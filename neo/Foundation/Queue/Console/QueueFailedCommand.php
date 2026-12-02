<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Queue\Payload;
use Neo\Foundation\Queue\QueueManager;
use Throwable;

/** Список упавших задач: `php cli queue:failed`. */
class QueueFailedCommand extends Command
{
    protected string $signature = 'queue:failed';

    protected string $description = 'Показывает упавшие задачи (таблица failed_jobs)';

    public function __construct(private readonly QueueManager $queues)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $rows = $this->queues->failed()->all();

        if ($rows === []) {
            $this->info('Упавших задач нет.');

            return self::SUCCESS;
        }

        $table = [];

        foreach ($rows as $row) {
            try {
                $job = (string) (Payload::decode((string) $row['payload'])['job'] ?? '?');
            } catch (Throwable) {
                $job = '(битый payload)';
            }

            $reason = strtok((string) $row['exception'], "\n");
            $table[] = [(string) $row['id'], (string) $row['failed_at'], (string) $row['connection'] . '/' . (string) $row['queue'], $job, mb_substr((string) $reason, 0, 70)];
        }

        $this->table(['ID', 'Когда', 'Очередь', 'Задача', 'Причина'], $table);
        $this->line('Повторить: php cli queue:retry <id|all>   Удалить: php cli queue:forget <id>   Очистить: php cli queue:flush');

        return self::SUCCESS;
    }
}
