<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Presentation\Admin\Registry;

/**
 * php cli admin:flush [--force] [--expired]
 * Стирает навсегда записи из корзины всех ресурсов админки (--expired: только старше admin.trash_days).
 */
final class AdminFlushCommand extends Command
{
    protected string $signature = 'admin:flush {--F|force : Не спрашивать подтверждение} {--E|expired : Только записи старше admin.trash_days}';

    protected string $description = 'Очищает корзину админки (мягко удалённые записи)';

    public function handle(): int
    {
        $registry = kernel(Registry::class);
        $days = (int) config('admin.trash_days', 7);
        $expired = (bool) $this->option('expired');
        $counts = [];

        foreach ($registry->resources() as $slug => $class) {
            if ($class::softColumn() !== null) {
                $counts[$slug] = $class::query(true)->count();
            }
        }

        $total = array_sum($counts);

        if ($total === 0) {
            $this->info('Корзина пуста.');

            return self::SUCCESS;
        }

        foreach ($counts as $slug => $count) {
            $count > 0 && $this->line("  {$slug}: {$count}");
        }

        if (!$this->option('force') && !$this->confirm('Стереть навсегда' . ($expired ? " записи старше {$days} дн." : ' ВСЕ записи из корзины') . '?')) {
            $this->comment('Отменено.');

            return self::SUCCESS;
        }

        $removed = 0;

        foreach ($registry->resources() as $class) {
            do {
                $batch = $expired ? $class::purge($days) : $class::flush();
                $removed += $batch;
            } while ($batch > 0);
        }

        $this->info("Стёрто записей: {$removed}.");

        return self::SUCCESS;
    }
}
