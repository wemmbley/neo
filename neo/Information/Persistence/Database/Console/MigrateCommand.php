<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Persistence\Database\Console\Concerns\HandlesSchemaPlans;
use Neo\Information\Persistence\Database\Migrations\Migrator;
use Neo\Information\Persistence\Database\Schema\Declarative\SchemaMigrator;
use Neo\Information\Persistence\Database\Schema\Declarative\SchemaPlan;
use Throwable;

class MigrateCommand extends Command
{
    use HandlesSchemaPlans;

    protected string $signature = 'migrate {--pretend : Показать план и SQL, ничего не выполняя} {--yes : Применить всё, включая удаления, без вопросов} {--safe : Не агрессивно: без удалений и переименований, остальное применить}';
    protected string $description = 'Выполняет миграции: legacy (up), затем декларативные (table). Таблицы и колонки, которых больше нет в миграциях, удаляются после подтверждения (или пропускаются в безопасном режиме)';

    public function __construct(
        private readonly Migrator $migrator,
        private readonly SchemaMigrator $schema,
    ) {
        parent::__construct();
    }

    /** Изменения файлов + удаление того, что осталось от пропавших файлов. */
    private function fullPlan(): SchemaPlan
    {
        return $this->schema->plan($this->renameResolver())->merge($this->schema->purgePlan());
    }

    private function safePlan(): SchemaPlan
    {
        return $this->schema->plan(null, true)->merge($this->schema->purgePlan(true));
    }

    public function handle(): int
    {
        # Схему меняет только один процесс за раз; параллельный запуск ждёт (migrations.lock_timeout, 60 с).
        try {
            return $this->option('pretend') ? $this->perform() : $this->migrator->exclusive(fn (): int => $this->perform(), fn (string $m) => $this->comment($m));
        } catch (\Neo\Information\Persistence\Database\Exceptions\DatabaseException $e) {
            return $this->fail($e);
        }
    }

    private function perform(): int
    {
        if ($this->option('yes') && $this->option('safe')) {
            $this->error('--yes и --safe взаимоисключающие.');

            return self::INVALID;
        }

        try {
            if ($this->option('pretend')) {
                return $this->pretend();
            }

            $done = $this->migrator->run(fn (string $n) => $this->info("Migrated: {$n}"));
            $plan = $this->option('safe') ? $this->safePlan() : $this->fullPlan();
        } catch (Throwable $e) {
            return $this->fail($e);
        }

        if ($done === [] && $plan->isEmpty()) {
            $this->info('Нечего мигрировать.');

            return self::SUCCESS;
        }

        if ($plan->isEmpty()) {
            return self::SUCCESS;
        }

        $this->printPlan($plan);

        if ($plan->destructive() !== [] && !$this->option('yes') && !$this->option('safe') && $this->interactive()) {
            switch ($this->chooseMode($plan->destructive())) {
                case 'cancel':
                    $this->comment('Отменено, ничего не изменено.');

                    return self::FAILURE;

                case 'safe':
                    try {
                        $plan = $this->safePlan();
                    } catch (Throwable $e) {
                        return $this->fail($e);
                    }
                    $this->info('Безопасный режим: удаления и переименования пропущены.');
                    $this->printPlan($plan);

                    return $this->applyPlan($this->schema, $plan, false);

                default:
                    return $this->applyPlan($this->schema, $plan, true);
            }
        }

        return $this->applyPlan($this->schema, $plan, (bool) $this->option('yes'));
    }

    private function pretend(): int
    {
        try {
            $pending = $this->migrator->pending();
            $plan = $this->option('safe') ? $this->safePlan() : $this->fullPlan();
        } catch (Throwable $e) {
            return $this->fail($e);
        }

        foreach ($pending as $name) {
            $this->line("Legacy: {$name} (будет выполнен up())");
        }

        if ($plan->isEmpty() && $pending === []) {
            $this->info('Нечего мигрировать.');

            return self::SUCCESS;
        }

        $this->printPlan($plan);
        $plan->isEmpty() || $this->printPretend($this->schema, $plan);

        return self::SUCCESS;
    }
}
