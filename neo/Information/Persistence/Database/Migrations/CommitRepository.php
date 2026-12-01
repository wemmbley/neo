<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Migrations;

use Neo\Information\Persistence\Database\Connection;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * История декларативных миграций (таблица `migrations_commits`). Одна строка: один коммит,
 * то есть изменение вклада одного файла. id сквозной. Снимок и операции хранятся в JSON.
 */
class CommitRepository
{
    public function __construct(private readonly Connection $connection, private readonly string $table = 'migrations_commits') {}

    public function ensureTable(): void
    {
        $schema = $this->connection->schema();

        if (!$schema->hasTable($this->table)) {
            $schema->create($this->table, function (Blueprint $t): void {
                $t->increments('id');
                $t->string('owner', 191);
                $t->string('migration', 191);
                $t->string('action', 16);
                $t->integer('batch')->default(0);
                $t->string('hash', 64);
                $t->longText('snapshot');
                $t->longText('operations');
                $t->string('created_at', 32);
            });

            return;
        }

        $this->upgrade();
    }

    /**
     * Таблица от прежней версии: добавляет `batch` (раньше его не было, откат был возможен только по номеру
     * коммита), раскладывает старые коммиты по батчам (один запуск = одинаковый created_at) и расширяет
     * snapshot/operations до longtext в MySQL (TEXT = 64 КБ, большие снимки обрезались бы или падали).
     */
    private function upgrade(): void
    {
        $schema = $this->connection->schema();

        if ($schema->hasColumn($this->table, 'batch')) {
            return;
        }

        $schema->table($this->table, function (Blueprint $t): void {
            $t->integer('batch')->default(0);
        });

        if ($this->connection->driver() === 'mysql') {
            $w = $this->connection->grammar->wrap(...);
            foreach (['snapshot', 'operations'] as $column) {
                $this->connection->statement('alter table ' . $w($this->table) . ' modify ' . $w($column) . ' longtext not null');
            }
        }

        $batch = 0;
        $last = null;

        foreach ($this->connection->table($this->table)->orderBy('id')->get() as $row) {
            if ($row['created_at'] !== $last) {
                $batch++;
                $last = $row['created_at'];
            }

            $this->connection->table($this->table)->where('id', '=', $row['id'])->update(['batch' => $batch]);
        }
    }

    /** @return list<array{id: int, owner: string, migration: string, action: string, batch: int, hash: string, snapshot: array, operations: list<array>, created_at: string}> */
    public function all(): array
    {
        if (!$this->connection->schema()->hasTable($this->table)) {
            return [];
        }

        $rows = $this->connection->table($this->table)->orderBy('id')->get();

        # Таблица от старой версии (без batch): батчи выводятся из created_at, как это сделает upgrade().
        $legacyBatch = 0;
        $lastStamp = null;
        $legacy = [];
        foreach ($rows as $r) {
            if (!array_key_exists('batch', $r)) {
                $r['created_at'] !== $lastStamp && $legacyBatch++;
                $lastStamp = $r['created_at'];
                $legacy[(int) $r['id']] = $legacyBatch;
            }
        }

        return array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'owner' => (string) $r['owner'],
            'migration' => (string) $r['migration'],
            'action' => (string) $r['action'],
            'batch' => (int) ($r['batch'] ?? $legacy[(int) $r['id']] ?? 0),
            'hash' => (string) $r['hash'],
            'snapshot' => json_decode((string) $r['snapshot'], true, 512, JSON_THROW_ON_ERROR),
            'operations' => json_decode((string) $r['operations'], true, 512, JSON_THROW_ON_ERROR),
            'created_at' => (string) $r['created_at'],
        ], $rows);
    }

    /** Последний коммит каждого файла: ключ `owner::migration`. */
    public function heads(): array
    {
        $heads = [];

        foreach ($this->all() as $row) {
            $heads[$row['owner'] . '::' . $row['migration']] = $row;
        }

        return $heads;
    }

    /** Номер следующего батча. Номера не переиспользуются: история только дописывается. */
    public function nextBatch(): int
    {
        $row = $this->connection->selectOne(
            'select max(' . $this->connection->grammar->wrap('batch') . ') as m from ' . $this->connection->grammar->wrap($this->table)
        );

        return (int) ($row['m'] ?? 0) + 1;
    }

    /** @param list<array> $operations */
    public function record(string $owner, string $migration, string $action, string $hash, array $snapshot, array $operations, int $batch = 0): int
    {
        return (int) $this->connection->table($this->table)->insertGetId([
            'owner' => $owner,
            'migration' => $migration,
            'action' => $action,
            'batch' => $batch,
            'hash' => $hash,
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'operations' => json_encode($operations, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
