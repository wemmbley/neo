<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\MemoryManager;

/**
 * Состояние демона Memory: движок, заполнение, счётчики, снимки.
 */
class MemoryStatusCommand extends Command
{
    protected string $signature = 'memory:status';

    protected string $description = 'Показывает состояние демона Memory (serve:memory)';

    public function handle(): int
    {
        /** @var MemoryManager $memory */
        $memory = kernel(MemoryManager::class);

        try {
            $stats = $memory->stats();
        } catch (MemoryException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $table = $stats['table'] ?? [];
        $server = $stats['server'] ?? [];
        $snapshot = $stats['snapshot'] ?? [];
        $counters = $stats['counters'] ?? [];
        $gets = max(1, (int) ($counters['get'] ?? 0));

        $this->info('Memory работает: ' . ($server['transport'] ?? '?') . ', pid ' . ($server['pid'] ?? '?') . ', аптайм ' . ($server['uptime'] ?? 0) . ' с');
        $this->table(['Параметр', 'Значение'], [
            ['Движок', (string) ($table['engine'] ?? '?') . (($table['recovered'] ?? false) ? ' (данные пережили перезапуск)' : '')],
            ['Ключей', (string) ($table['entries'] ?? 0)],
            ['Занято', self::bytes((int) ($table['live_bytes'] ?? 0)) . ' из ' . self::bytes((int) ($table['capacity'] ?? 0))],
            ['Мусор до уплотнения', self::bytes((int) ($table['garbage_bytes'] ?? 0))],
            ['Соединений', (string) ($server['connections'] ?? 0) . ' (всего ' . ($server['connections_total'] ?? 0) . ')'],
            ['Чтений / попаданий', ($counters['get'] ?? 0) . ' / ' . ($counters['hit'] ?? 0) . ' (' . round(100 * ((int) ($counters['hit'] ?? 0)) / $gets) . '%)'],
            ['Записей / удалений', ($counters['set'] ?? 0) . ' / ' . ($counters['delete'] ?? 0)],
            ['Снимок', ($snapshot['enabled'] ?? false) ? ($snapshot['path'] ?? '') . ', раз в ' . ($snapshot['interval'] ?? 0) . ' с' : 'выключен'],
            ['Последний снимок', ($snapshot['last_at'] ?? null) ? date('Y-m-d H:i:s', (int) $snapshot['last_at']) . ', ' . ($snapshot['last_rows'] ?? 0) . ' строк' : '—'],
            ['Хранить в sqlite', ($snapshot['retention_days'] ?? 0) . ' дн.'],
            ['HTTP API', (string) ($server['http'] ?? 'выключен')],
        ]);

        if (!empty($snapshot['error'])) {
            $this->warn('Ошибка снимков: ' . $snapshot['error']);
        }

        return self::SUCCESS;
    }

    private static function bytes(int $bytes): string
    {
        return match (true) {
            $bytes >= 1_073_741_824 => round($bytes / 1_073_741_824, 2) . ' ГБ',
            $bytes >= 1_048_576 => round($bytes / 1_048_576, 2) . ' МБ',
            $bytes >= 1024 => round($bytes / 1024, 1) . ' КБ',
            default => $bytes . ' Б',
        };
    }
}
