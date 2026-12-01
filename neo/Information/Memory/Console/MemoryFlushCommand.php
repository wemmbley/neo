<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\MemoryBootstrap;
use Neo\Information\Memory\MemoryManager;

/**
 * Очистка демона Memory целиком или по префиксу ключей.
 */
class MemoryFlushCommand extends Command
{
    protected string $signature = 'memory:flush {--prefix= : Удалить только ключи с этим префиксом} {--force : Без вопроса} {--destroy : Удалить сегмент shm (демон должен быть остановлен)}';

    protected string $description = 'Очищает хранилище Memory (всё или по префиксу)';

    public function handle(): int
    {
        if ($this->option('destroy')) {
            $settings = kernel(\Neo\Information\Memory\Config\MemorySettings::class);

            return MemoryBootstrap::destroy($settings->shmKey())
                ? $this->done('Сегмент shm помечен на удаление (освободится после отключения демона).')
                : $this->fail('Сегмент shm не найден или недоступен.');
        }

        $prefix = (string) $this->option('prefix');

        if (!$this->option('force') && !$this->confirm($prefix === '' ? 'Удалить ВСЕ данные Memory?' : "Удалить ключи с префиксом «{$prefix}»?")) {
            $this->line('Отменено.');

            return self::SUCCESS;
        }

        try {
            $count = kernel(MemoryManager::class)->flushPrefix($prefix);
        } catch (MemoryException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->done("Удалено ключей: {$count}.");
    }

    private function done(string $message): int
    {
        $this->info($message);

        return self::SUCCESS;
    }

    private function fail(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
