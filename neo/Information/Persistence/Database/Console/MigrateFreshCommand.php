<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Persistence\Database\Console\Concerns\HandlesSchemaPlans;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Migrations\Migrator;
use Neo\Information\Persistence\Database\Schema\Declarative\SchemaMigrator;

class MigrateFreshCommand extends Command
{
    use HandlesSchemaPlans;

    protected string $signature = 'migrate:fresh {--seed} {--force : Без подтверждения (обязательно в production и вне терминала)}';
    protected string $description = 'Удаляет все таблицы и выполняет миграции заново';

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly Migrator $migrator,
        private readonly SchemaMigrator $schema,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        # Схему меняет только один процесс за раз; параллельный запуск ждёт (migrations.lock_timeout, 60 с).
        try {
            return $this->migrator->exclusive(fn (): int => $this->perform(), fn (string $m) => $this->comment($m));
        } catch (\Neo\Information\Persistence\Database\Exceptions\DatabaseException $e) {
            return $this->fail($e);
        }
    }

    private function perform(): int
    {
        $conn = $this->db->connection();
        $schema = $conn->schema();

        # Команда стирает ВСЕ таблицы базы: без явного согласия не запускается.
        if (!$this->option('force')) {
            $env = (string) (function_exists('env') ? env('APP_ENV', 'production') : 'production');

            if ($env === 'production' || !$this->interactive()) {
                $this->error("migrate:fresh удалит все таблицы (APP_ENV={$env}). Передайте --force, если это действительно нужно.");

                return self::FAILURE;
            }

            if (!$this->ask('Удалить ВСЕ таблицы базы и накатить миграции заново?')) {
                $this->comment('Отменено.');

                return self::FAILURE;
            }
        }

        $schema->disableForeignKeyConstraints();

        $tables = $conn->driver() === 'mysql'
            ? array_map(static fn (array $r) => reset($r), $conn->select('show tables'))
            : array_column($conn->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"), 'name');

        foreach ($tables as $table) {
            $schema->drop((string) $table);
        }

        $schema->enableForeignKeyConstraints();

        $this->migrator->run(fn (string $n) => $this->info("Migrated: {$n}"));

        # Таблицы удалены вместе с историей коммитов: декларативные файлы применяются с нуля.
        $this->schema->execute($this->schema->plan(), true, null, fn (string $l) => $this->info('Commit ' . $l));

        if ($this->option('seed')) {
            return (int) kernel(DbSeedCommand::class)->handle();
        }

        return self::SUCCESS;
    }
}
