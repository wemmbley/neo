<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\MemoryManager;
use Neo\Information\Memory\Server\Snapshot;

/**
 * Чистка по CRON: записи старше cache.memory.cleanup.retention_days (по умолчанию 7 дней) в sqlite-файле
 * демона, просроченные ключи в арене. Если демон запущен, чистку делает он (живые ключи освежаются);
 * если его нет, команда работает с файлом напрямую.
 *
 *   0 4 * * *  php /var/www/cli memory:prune
 */
class MemoryPruneCommand extends Command
{
    protected string $signature = 'memory:prune {--days= : Срок хранения, дней (по умолчанию из настроек)}';

    protected string $description = 'Удаляет из состояния и журнала Memory записи старше срока хранения (для CRON)';

    public function handle(): int
    {
        /** @var MemorySettings $settings */
        $settings = kernel(MemorySettings::class);
        $days = $this->option('days') !== null && $this->option('days') !== false && $this->option('days') !== ''
            ? max(0, (int) $this->option('days'))
            : $settings->retentionDays();

        $memory = kernel(MemoryManager::class);

        if ($days === $settings->retentionDays() && $memory->ping()) {
            try {
                $this->info('Демон запущен, чистка на его стороне: ' . $memory->cleanup());

                return self::SUCCESS;
            } catch (MemoryException $e) {
                $this->warn($e->getMessage());
            }
        }

        $path = $settings->snapshotPath();

        if (!is_file($path)) {
            $this->line("Снимка нет ({$path}), чистить нечего.");

            return self::SUCCESS;
        }

        $snapshot = new Snapshot($path);
        $result = $snapshot->cleanup($days);
        $stale = $snapshot->dropStale($days);
        $snapshot->close();

        $this->info("sqlite: просроченных {$result['expired']}, старых {$stale}, строк журнала {$result['log']}.");

        return self::SUCCESS;
    }
}
