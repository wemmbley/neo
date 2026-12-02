<?php

declare(strict_types=1);

namespace Neo\Communication\Notification\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Persistence\Database\DatabaseManager;

/** Чистит прочитанные уведомления старше N дней: `php cli notifications:prune --days=90`. */
class NotificationsPruneCommand extends Command
{
    protected string $signature = 'notifications:prune {--days=90 : Хранить прочитанные уведомления N дней}';

    protected string $description = 'Удаляет старые прочитанные уведомления из таблицы notifications';

    public function __construct(private readonly DatabaseManager $db)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $config = (array) config('notifications.database', []);
        $border = date('Y-m-d H:i:s', time() - max(1, (int) $this->option('days')) * 86400);

        $deleted = $this->db->connection($config['connection'] ?? null)
            ->table((string) ($config['table'] ?? 'notifications'))
            ->whereNotNull('read_at')
            ->where('read_at', '<', $border)
            ->delete();

        $this->info("Удалено уведомлений: {$deleted}.");

        return self::SUCCESS;
    }
}
