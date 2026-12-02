<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Queue\QueueManager;
use Throwable;

/**
 * Возвращает упавшие задачи в очередь:
 *   php cli queue:retry 5            одну (по id или uuid)
 *   php cli queue:retry 5 7 9        несколько
 *   php cli queue:retry all          все
 */
class QueueRetryCommand extends Command
{
    protected string $signature = 'queue:retry {id* : id или uuid упавшей задачи, либо слово all}';

    protected string $description = 'Возвращает упавшие задачи обратно в очередь';

    public function __construct(private readonly QueueManager $queues)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $failed = $this->queues->failed();
        $ids = (array) $this->argument('id');

        $rows = in_array('all', $ids, true)
            ? $failed->all()
            : array_values(array_filter(array_map(static fn (string $id): ?array => $failed->find($id), $ids)));

        if ($rows === []) {
            $this->warn('Нечего повторять: задачи не найдены.');

            return self::FAILURE;
        }

        $retried = 0;

        foreach ($rows as $row) {
            try {
                # Payload остаётся прежним (подпись и uuid те же), попытки в очереди начнутся заново.
                $this->queues->connection((string) $row['connection'])->push((string) $row['payload'], (string) $row['queue']);
                $failed->forget((string) $row['id']);
                $retried++;
            } catch (Throwable $e) {
                $this->error('Задача #' . $row['id'] . ' не возвращена: ' . $e->getMessage());
            }
        }

        $this->info("Возвращено в очередь: {$retried}.");

        return self::SUCCESS;
    }
}
