<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Queue\QueueManager;

/** Удаляет ожидающие задачи очереди: `php cli queue:clear --queue=default`. */
class QueueClearCommand extends Command
{
    protected string $signature = 'queue:clear {--connection= : Соединение очереди} {--queue= : Имя очереди (по умолчанию очередь соединения)}';

    protected string $description = 'Удаляет все ожидающие задачи очереди (выполняющиеся не трогает)';

    public function __construct(private readonly QueueManager $queues)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $connection = (string) ($this->option('connection') ?: $this->queues->getDefaultConnection());
        $queue = (string) ($this->option('queue') ?: $this->queues->defaultQueue($connection));

        if (!$this->confirm("Удалить все ожидающие задачи очереди [{$queue}] соединения [{$connection}]?")) {
            $this->line('Отменено.');

            return self::SUCCESS;
        }

        $this->info('Удалено задач: ' . $this->queues->connection($connection)->clear($queue) . '.');

        return self::SUCCESS;
    }
}
