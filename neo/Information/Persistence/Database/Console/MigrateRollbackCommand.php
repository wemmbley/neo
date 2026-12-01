<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Persistence\Database\Console\Concerns\HandlesSchemaPlans;
use Neo\Information\Persistence\Database\Migrations\Migrator;
use Neo\Information\Persistence\Database\Schema\Declarative\SchemaMigrator;
use Throwable;

class MigrateRollbackCommand extends Command
{
    use HandlesSchemaPlans;

    protected string $signature = 'migrate:rollback {--step=1 : Сколько последних батчей (запусков migrate) откатить} {--to= : Вернуть структуру к состоянию после коммита ID (декларативные)} {--file= : Ограничить откат одной миграцией} {--pretend} {--yes}';
    protected string $description = 'Откатывает последний батч: декларативные (структура) и legacy (down). --step=N: N батчей. --to=ID: вернуть схему к коммиту';

    public function __construct(
        private readonly Migrator $migrator,
        private readonly SchemaMigrator $schema,
    ) {
        parent::__construct();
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
        $to = $this->option('to');
        $step = $this->option('step');

        if ($to !== null && !ctype_digit((string) $to)) {
            $this->error('--to ожидает номер коммита (см. migrate:log).');

            return self::INVALID;
        }

        if (!ctype_digit((string) $step) || (int) $step < 1) {
            $this->error('--step ожидает целое число ≥ 1.');

            return self::INVALID;
        }

        try {
            $plan = $to !== null
                ? $this->schema->rollbackPlan((int) $to, $this->option('file'))
                : $this->schema->rollbackBatchesPlan((int) $step, $this->option('file'));
        } catch (Throwable $e) {
            return $this->fail($e);
        }

        $code = self::SUCCESS;

        if ($plan->isEmpty()) {
            $to !== null && $this->info("После коммита #{$to} изменений нет.");
        } else {
            $this->printPlan($plan);
            $this->comment('Откат возвращает только структуру: данные удалённых колонок и таблиц не восстанавливаются.');

            if ($this->option('pretend')) {
                $this->printPretend($this->schema, $plan);
            } else {
                $code = $this->applyPlan($this->schema, $plan, (bool) $this->option('yes'));
            }
        }

        # Legacy-миграции (up/down) откатываются по своим батчам, только когда не указан --to/--file.
        $legacy = 0;
        if ($code === self::SUCCESS && $to === null && $this->option('file') === null && !$this->option('pretend')) {
            try {
                for ($i = 0; $i < (int) $step; $i++) {
                    $legacy += count($this->migrator->rollback(fn (string $n) => $this->info("Rolled back: {$n}")));
                }
            } catch (Throwable $e) {
                return $this->fail($e);
            }
        }

        if ($plan->isEmpty() && $legacy === 0 && $to === null) {
            $this->info('Нечего откатывать.');
        }

        return $code;
    }
}
