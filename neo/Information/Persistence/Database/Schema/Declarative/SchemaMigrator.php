<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Schema\Declarative;

use Closure;
use Neo\Information\Persistence\Database\Connection;
use Neo\Information\Persistence\Database\Exceptions\ConfirmationRequiredException;
use Neo\Information\Persistence\Database\Exceptions\DatabaseException;
use Neo\Information\Persistence\Database\Exceptions\SchemaConflictException;
use Neo\Information\Persistence\Database\Migrations\CommitRepository;
use Neo\Information\Persistence\Database\Migrations\Migrator;

/**
 * Декларативные миграции: файл с table() описывает желаемое состояние, Neo считает разницу
 * с последним закоммиченным состоянием файла (или с реальной таблицей при первом коммите),
 * применяет её и пишет коммит в `migrations_commits`.
 */
class SchemaMigrator
{
    private ?CommitRepository $commits = null;

    private int $currentBatch = 0;

    public function __construct(private readonly Migrator $migrator) {}

    private function conn(): Connection
    {
        return $this->migrator->connection();
    }

    public function commits(): CommitRepository
    {
        return $this->commits ??= new CommitRepository($this->conn(), (string) $this->migrator->config('commits_table', 'migrations_commits'));
    }

    private function ddl(): DdlBuilder
    {
        return new DdlBuilder($this->conn()->driver(), $this->conn()->grammar);
    }

    /* ---------------------------------------------------------------- планы */

    /**
     * Читает файлы миграций: [entries, hashes, contributions, registry].
     *
     * @return array{0: array<string, array>, 1: array<string, string>, 2: array<string, array>, 3: SchemaRegistry}
     */
    private function collect(): array
    {
        $conn = $this->conn();
        $contributions = $hashes = $entries = [];

        foreach ($this->migrator->declarative() as $e) {
            $key = $e['owner'] . '::' . $e['name'];

            if (isset($entries[$key])) {
                throw new SchemaConflictException("Миграция {$key} найдена дважды.");
            }

            $entries[$key] = $e;
            $hashes[$key] = (string) sha1_file($e['file']);
            $contributions[$key] = Recorder::contribution($e['migration'], $conn);
        }

        return [$entries, $hashes, $contributions, new SchemaRegistry($contributions)];
    }

    /**
     * План изменений файлов.
     *
     * $safe = «не агрессивно»: ничего не удаляется и не переименовывается (колонки, таблицы, смена типа),
     * всё остальное применяется. Пропущенное остаётся в БД и в снимке, а файл помечается как неприменённый
     * до конца (hash пустой), поэтому следующий migrate снова предложит эти операции.
     *
     * @param (Closure(string, string, string): bool)|null $askRename
     */
    public function plan(?Closure $askRename = null, bool $safe = false): SchemaPlan
    {
        $conn = $this->conn();
        $intro = new Introspector($conn);
        $cmp = new SchemaComparator($askRename, $safe);

        [$entries, $hashes, $contributions, $registry] = $this->collect();
        $heads = $this->commits()->heads();

        $headCreated = [];
        foreach ($heads as $h) {
            foreach ($h['snapshot']['tables'] ?? [] as $t => $d) {
                if (($d['mode'] ?? '') === 'create') {
                    $headCreated[$t] = true;
                }
            }
        }

        $items = $creates = $rest = $warnings = [];

        foreach ($contributions as $key => $contribution) {
            $head = $heads[$key] ?? null;
            $base = $head['snapshot']['tables'] ?? [];
            $old = $base;

            # Дрейф: таблицу из снимка удалили руками. Считаем её новой, чтобы пересоздать, а не падать на ALTER.
            $missing = [];
            foreach ($old as $table => $_) {
                if (!$intro->exists($table)) {
                    $missing[] = $table;
                    unset($old[$table]);
                }
            }

            if ($head !== null && $head['hash'] === $hashes[$key] && $missing === []) {
                continue;
            }

            $ops = $skipped = [];

            foreach ($contribution['tables'] as $table => $def) {
                $new = SchemaComparator::definition($def);

                if (isset($old[$table])) {
                    $ops = [...$ops, ...$cmp->diff($table, SchemaComparator::definition($old[$table]), $new)];
                } elseif ($intro->exists($table)) {
                    $physical = $intro->table($table);
                    $ops = [...$ops, ...$cmp->diff($table, $physical, $new, true)];

                    $hints = array_filter(array_map(static fn (array $c) => $c['renamedFrom'] ?? null, $def['columns']));
                    $extras = array_diff(array_keys($physical['columns']), $registry->columnsOf($table), $hints);
                    if ($extras !== []) {
                        $warnings[] = "Таблица {$table} уже существует, колонки вне деклараций оставлены как есть: " . implode(', ', $extras) . '.';
                    }
                } elseif ($def['mode'] === 'create') {
                    $ops[] = $cmp->createTable($table, $new);
                } else {
                    if ($registry->creator($table) === null && !isset($headCreated[$table])) {
                        throw new SchemaConflictException(
                            "Файл {$key} расширяет таблицу [{$table}], но её никто не создаёт и в БД её нет."
                        );
                    }
                    $ops = [...$ops, ...$cmp->diff($table, SchemaComparator::emptyTable(), $new)];
                }
            }

            # Таблицы, которые файл раньше вносил, а теперь нет.
            foreach ($old as $table => $oldDef) {
                if (isset($contribution['tables'][$table])) {
                    continue;
                }

                if (($oldDef['mode'] ?? 'create') === 'extend') {
                    # Файл лишь расширял чужую таблицу: убираем только его колонки, а не всю таблицу.
                    $ops = [...$ops, ...$cmp->diff($table, SchemaComparator::definition($oldDef), SchemaComparator::emptyTable())];
                    continue;
                }

                $this->assertNobodyElseUses($table, $key, $contributions, $heads);
                $op = $cmp->dropTable($table, $oldDef);
                $safe ? $skipped[] = $op : $ops[] = $op;
            }

            $skipped = [...$cmp->takeSkipped(), ...$skipped];

            $snapshot = $contribution;
            $hash = $hashes[$key];

            if ($skipped !== []) {
                # Пропущенное остаётся в БД, значит и в снимке: убираем его действие из вклада файла.
                $tables = $contribution['tables'];
                foreach (array_reverse($skipped) as $op) {
                    $op->unapplyTo($tables);
                }
                $snapshot = ['tables' => $tables];
                $hash = '';

                foreach ($skipped as $op) {
                    if ($op->kind === 'dropColumn' && empty($op->get('def')['nullable']) && ($op->get('def')['default'] ?? null) === null) {
                        $warnings[] = "Колонка {$op->table}.{$op->get('column')} осталась NOT NULL без default: вставки без неё будут падать, пока её не удалят.";
                    }
                }
            }

            $label = $head === null ? 'новая' : ($missing !== [] ? 'восстановлена (таблицы нет в БД)' : 'изменена');
            $items[] = new PlanItem(
                $entries[$key]['owner'], $entries[$key]['name'], 'apply', $hash, $snapshot, $ops, $label, $base, $skipped,
            );

            foreach ($ops as $op) {
                $op->kind === 'createTable' ? $creates[] = $op : $rest[] = $op;
            }
        }

        return new SchemaPlan($items, [...$this->orderCreates($creates), ...$this->groupByTable($rest)], $warnings);
    }

    /** Файлы, которых больше нет, но их вклад остался в БД. @return list<array{key: string, row: array}> */
    public function orphans(): array
    {
        $present = [];
        foreach ($this->migrator->declarative() as $e) {
            $present[$e['owner'] . '::' . $e['name']] = true;
        }

        $out = [];
        foreach ($this->commits()->heads() as $key => $row) {
            if (!isset($present[$key]) && ($row['snapshot']['tables'] ?? []) !== []) {
                $out[] = ['key' => $key, 'row' => $row];
            }
        }

        return $out;
    }

    /**
     * Удаляет из БД всё, что осталось от пропавших файлов.
     *
     * Не трогает то, что объявлено живыми файлами: при переименовании файла (A.php → B.php) старый A становится
     * орфаном, но его таблица теперь принадлежит B и удаляться не должна. $safe: орфаны только перечисляются.
     */
    public function purgePlan(bool $safe = false): SchemaPlan
    {
        $orphans = $this->orphans();

        if ($orphans === []) {
            return new SchemaPlan([], []);
        }

        if ($safe) {
            return new SchemaPlan([], [], array_map(
                static fn (array $o): string => "Файла {$o['key']} больше нет, его структура оставлена в БД (безопасный режим).",
                $orphans,
            ));
        }

        [, , $contributions] = $this->collect();
        $intro = new Introspector($this->conn());
        $cmp = new SchemaComparator();
        $heads = $this->commits()->heads();
        $orphanKeys = array_column($orphans, 'key');

        $items = $sequence = $warnings = [];

        foreach ($orphans as ['key' => $key, 'row' => $row]) {
            $ops = [];

            foreach ($row['snapshot']['tables'] as $table => $def) {
                if (!$intro->exists($table)) {
                    continue;
                }

                $live = $this->declaredBy($contributions, $table);

                if (($def['mode'] ?? 'create') === 'create') {
                    if ($live !== null) {
                        $warnings[] = "Таблица {$table} из {$key} теперь объявлена другим файлом, оставлена.";
                        continue;
                    }

                    try {
                        $this->assertNobodyElseUses($table, $key, [], $heads, $orphanKeys);
                    } catch (SchemaConflictException $e) {
                        $warnings[] = $e->getMessage() . ' Таблица оставлена.';
                        continue;
                    }

                    $ops[] = $cmp->dropTable($table, $def);
                    continue;
                }

                foreach ($cmp->diff($table, SchemaComparator::definition($def), SchemaComparator::emptyTable()) as $op) {
                    # Колонки и индексы, которые живой файл всё ещё объявляет, не удаляем.
                    $name = $op->get('column') ?? $op->get('name');
                    $kept = match ($op->kind) {
                        'dropColumn' => isset($live['columns'][$name]),
                        'dropIndex' => isset($live['indexes'][$name]),
                        'dropForeign' => isset($live['foreign'][$name]),
                        default => false,
                    };
                    $kept || $ops[] = $op;
                }
            }

            $items[] = new PlanItem($row['owner'], $row['migration'], 'purge', '', ['tables' => []], $ops, 'орфан', $row['snapshot']['tables']);
            $sequence = [...$sequence, ...$ops];
        }

        return new SchemaPlan($items, $sequence, $warnings);
    }

    /**
     * Что живые файлы объявляют в таблице; null, если таблицу не объявляет никто.
     *
     * @param array<string, array{tables: array}> $contributions
     * @return array{columns: array<string, true>, indexes: array<string, true>, foreign: array<string, true>}|null
     */
    private function declaredBy(array $contributions, string $table): ?array
    {
        $out = null;

        foreach ($contributions as $c) {
            if (!isset($c['tables'][$table])) {
                continue;
            }

            $out ??= ['columns' => [], 'indexes' => [], 'foreign' => []];
            $t = $c['tables'][$table];

            foreach (array_keys($t['columns'] ?? []) as $n) {
                $out['columns'][$n] = true;
            }
            foreach (array_keys($t['indexes'] ?? []) as $n) {
                $out['indexes'][$n] = true;
            }
            foreach (array_keys($t['foreign'] ?? []) as $n) {
                $out['foreign'][$n] = true;
            }
        }

        return $out;
    }

    /**
     * Какие коммиты сейчас действуют (не откачены). Откат это коммит action=rollback со списком
     * `reverts` в снимке; откат отката снова включает то, что тот снимал.
     *
     * @param list<array> $rows
     * @return array<int, array> id => строка (только apply/purge)
     */
    private function activeCommits(array $rows): array
    {
        $byId = [];
        foreach ($rows as $r) {
            $byId[$r['id']] = $r;
        }

        $live = [];
        $undo = $redo = null;

        $undo = function (int $id) use (&$undo, &$redo, &$live, $byId): void {
            $live[$id] = false;
            if (($byId[$id]['action'] ?? '') === 'rollback') {
                foreach ($byId[$id]['snapshot']['reverts'] ?? [] as $x) {
                    $redo((int) $x);
                }
            }
        };
        $redo = function (int $id) use (&$undo, &$redo, &$live, $byId): void {
            $live[$id] = true;
            if (($byId[$id]['action'] ?? '') === 'rollback') {
                foreach ($byId[$id]['snapshot']['reverts'] ?? [] as $x) {
                    $undo((int) $x);
                }
            }
        };

        foreach ($rows as $r) {
            $live[$r['id']] = true;

            if ($r['action'] === 'rollback') {
                $ids = array_map('intval', $r['snapshot']['reverts'] ?? []);
                rsort($ids);
                foreach ($ids as $id) {
                    isset($byId[$id]) && $undo($id);
                }
            }
        }

        return array_filter($byId, static fn (array $r, int $id): bool => ($live[$id] ?? false) && $r['action'] !== 'rollback', ARRAY_FILTER_USE_BOTH);
    }

    private static function matchesFile(array $r, ?string $file): bool
    {
        return $file === null || $file === $r['migration'] || $file === $r['owner'] . '::' . $r['migration'];
    }

    /**
     * Откат последних $steps батчей (один `migrate` = один батч); $file ограничивает откат одной миграцией.
     * Откатывает только действующие коммиты, поэтому повторный `migrate:rollback` идёт на шаг глубже,
     * а не «откатывает откат».
     */
    public function rollbackBatchesPlan(int $steps = 1, ?string $file = null): SchemaPlan
    {
        $rows = $this->commits()->all();

        if ($file !== null && array_filter($rows, fn (array $r) => self::matchesFile($r, $file)) === []) {
            throw new DatabaseException("В истории нет миграции [{$file}].");
        }

        $active = array_filter($this->activeCommits($rows), fn (array $r) => self::matchesFile($r, $file));
        $batches = array_values(array_unique(array_column($active, 'batch')));
        rsort($batches);
        $chosen = array_slice($batches, 0, max(1, $steps));

        $targets = array_filter($active, static fn (array $r) => in_array($r['batch'], $chosen, true));

        return $this->invert(array_values($targets), $rows, 'откат батча ' . implode(',', $chosen));
    }

    /** Возвращает структуру к состоянию на момент коммита $toId (reset-подобный откат, для экспертов). */
    public function rollbackPlan(int $toId, ?string $file = null): SchemaPlan
    {
        $rows = $this->commits()->all();

        if ($file !== null && array_filter($rows, fn (array $r) => self::matchesFile($r, $file)) === []) {
            throw new DatabaseException("В истории нет миграции [{$file}].");
        }

        $targets = array_filter($rows, fn (array $r) => $r['id'] > $toId && self::matchesFile($r, $file));

        return $this->invert(array_values($targets), $rows, "откат к #{$toId}");
    }

    /**
     * Обратный план для набора коммитов.
     *
     * @param list<array> $targets
     * @param list<array> $rows вся история
     */
    private function invert(array $targets, array $rows, string $label): SchemaPlan
    {
        usort($targets, static fn (array $a, array $b) => $b['id'] <=> $a['id']);

        $heads = $this->commits()->heads();
        $sequence = $perKey = $undo = $reverts = $warnings = [];

        foreach ($targets as $row) {
            $key = $row['owner'] . '::' . $row['migration'];
            $reverts[$key][] = $row['id'];
            $perKey[$key] ??= [];

            foreach (array_reverse($row['operations']) as $raw) {
                $op = Operation::fromArray($raw);
                [$inverse, $warning] = $op->inverse();
                $sequence[] = $inverse;
                $perKey[$key][] = $inverse;
                $undo[$key][] = $op;
                $warning !== null && $warnings[] = $warning;
            }
        }

        # Хэш для восстановленного файла: последний ещё действующий коммит файла, иначе пусто (файл будет применён заново).
        $survivors = array_diff_key($this->activeCommits($rows), array_flip(array_merge([], ...array_values($reverts) ?: [[]])));

        $items = [];
        foreach ($perKey as $key => $ops) {
            [$owner, $name] = explode('::', $key, 2);
            $base = $heads[$key]['snapshot']['tables'] ?? [];
            $tables = $base;

            foreach ($undo[$key] ?? [] as $op) {
                $op->unapplyTo($tables);
            }

            $hash = '';
            foreach ($survivors as $r) {
                if ($r['owner'] === $owner && $r['migration'] === $name) {
                    $hash = $r['hash'];
                }
            }

            $items[] = new PlanItem(
                $owner, $name, 'rollback', $hash, ['tables' => $tables, 'reverts' => $reverts[$key]], $ops, $label, $base,
            );
        }

        return new SchemaPlan($items, $sequence, $warnings);
    }

    /* ----------------------------------------------------------- выполнение */

    /**
     * @param (Closure(list<Operation>): bool)|null $confirm спросить подтверждение; null: не интерактивно
     * @param (Closure(string): void)|null $report
     * @return bool false: пользователь отказался
     */
    public function execute(SchemaPlan $plan, bool $yes = false, ?Closure $confirm = null, ?Closure $report = null): bool
    {
        if ($plan->isEmpty()) {
            return true;
        }

        $destructive = $plan->destructive();

        if ($destructive !== [] && !$yes) {
            if ($confirm === null) {
                throw new ConfirmationRequiredException(
                    "План содержит разрушающие операции:\n  - "
                    . implode("\n  - ", array_map(static fn (Operation $o) => $o->describe(), $destructive))
                    . "\nЗапустите команду в терминале и подтвердите, передайте --yes (применить всё) или --safe (без удалений и переименований)."
                );
            }
            if (!$confirm($destructive)) {
                return false;
            }
        }

        $conn = $this->conn();
        $repo = $this->commits();
        $repo->ensureTable();

        $record = function (PlanItem $item, int $batch, ?array $applied = null) use ($repo, $report): void {
            $ops = $item->operations;
            $snapshot = $item->snapshot;
            $hash = $item->hash;

            if ($applied !== null) {
                # Сбой посреди плана: пишем только выполненное, остаток вычитаем из снимка, файл остаётся «неприменённым».
                $done = array_values(array_filter($ops, static fn (Operation $o) => in_array($o, $applied, true)));
                if ($done === []) {
                    return;
                }
                $tables = $snapshot['tables'];
                foreach (array_reverse(array_values(array_filter($ops, static fn (Operation $o) => !in_array($o, $applied, true)))) as $op) {
                    $op->unapplyTo($tables);
                }
                $snapshot = ['tables' => $tables] + array_diff_key($snapshot, ['tables' => 1]);
                $ops = $done;
                $hash = '';
            } elseif ($item->action === 'apply' && $ops === [] && $item->skipped !== [] && $item->base == $snapshot["tables"]) {
                return; # безопасный режим, ничего нового: не засоряем историю пустыми коммитами
            }

            $id = $repo->record(
                $item->owner, $item->name, $item->action, $hash, $snapshot,
                array_map(static fn (Operation $o) => $o->toArray(), $ops),
                $this->currentBatch,
            );
            $report && $report("#{$id} {$item->key()} [{$item->action}]");
        };

        $this->currentBatch = $repo->nextBatch();

        if ($this->ddl()->mysql()) {
            # DDL в MySQL неявно коммитится, откатить частично применённый план нельзя: сохраняем прогресс.
            $applied = [];
            try {
                $this->applySequence($plan->sequence, $report, $applied);
            } catch (\Throwable $e) {
                foreach ($plan->items as $item) {
                    $record($item, $this->currentBatch, $applied);
                }

                throw new DatabaseException(
                    'Применено операций: ' . count($applied) . ' из ' . count($plan->sequence)
                    . '. Прогресс сохранён, исправьте причину и запустите migrate снова. Причина: ' . $e->getMessage(),
                    0,
                    $e,
                );
            }

            foreach ($plan->items as $item) {
                $record($item, $this->currentBatch);
            }

            return true;
        }

        $run = function () use ($plan, $record): void {
            $this->applySequence($plan->sequence, null);

            foreach ($plan->items as $item) {
                $record($item, $this->currentBatch);
            }
        };

        $conn->unprepared('PRAGMA foreign_keys = OFF');
        try {
            $conn->transaction($run);
        } finally {
            $conn->unprepared('PRAGMA foreign_keys = ON');
        }

        return true;
    }

    /** SQL плана без выполнения. @return list<string> */
    public function pretend(SchemaPlan $plan): array
    {
        $ddl = $this->ddl();
        $out = [];

        foreach ($this->segments($plan->sequence) as [$table, $ops, $rebuild]) {
            if ($rebuild) {
                $out[] = "-- sqlite: таблица {$table} будет пересобрана (создать новую, перенести данные, подменить):";
                foreach ($ops as $op) {
                    $out[] = '--   ' . $op->describe();
                }
                continue;
            }
            foreach ($ops as $op) {
                foreach ($ddl->statements($op) as $sql) {
                    $out[] = $sql . ';';
                }
            }
        }

        return $out;
    }

    /**
     * @param list<Operation> $sequence
     * @param list<Operation> $applied сюда складываются выполненные операции (для сохранения прогресса)
     */
    private function applySequence(array $sequence, ?Closure $report, array &$applied = []): void
    {
        $conn = $this->conn();
        $ddl = $this->ddl();
        $rebuilder = new SqliteRebuilder($conn, $ddl, new Introspector($conn));
        $rebuilt = false;

        foreach ($this->segments($sequence) as [$table, $ops, $rebuild]) {
            if ($rebuild) {
                $rebuilder->rebuild($table, $ops);
                $rebuilt = true;
                array_push($applied, ...$ops);
                continue;
            }
            foreach ($ops as $op) {
                foreach ($ddl->statements($op) as $sql) {
                    $conn->statement($sql);
                }
                $applied[] = $op;
            }
        }

        if ($rebuilt) {
            $violations = $conn->select('pragma foreign_key_check');
            if ($violations !== []) {
                $v = $violations[0];
                throw new DatabaseException(
                    "После пересборки нарушена целостность внешних ключей (таблица {$v['table']}, строка {$v['rowid']} → {$v['parent']}). Изменения отменены."
                );
            }
        }
    }

    /**
     * Делит операции на сегменты: подряд идущие операции одной таблицы; create/drop таблицы стоят отдельно.
     * Для sqlite сегмент пересобирается целиком, если в нём есть операция, которую нельзя выразить ALTER.
     *
     * @param list<Operation> $sequence
     * @return list<array{0: string, 1: list<Operation>, 2: bool}>
     */
    private function segments(array $sequence): array
    {
        $ddl = $this->ddl();
        $segments = [];
        $current = null;

        foreach ($sequence as $op) {
            $tableLevel = in_array($op->kind, ['createTable', 'dropTable'], true);

            if ($tableLevel) {
                $current = null;
                $segments[] = [$op->table, [$op], false];
                continue;
            }

            if ($current === null || $segments[$current][0] !== $op->table) {
                $segments[] = [$op->table, [], false];
                $current = array_key_last($segments);
            }

            $segments[$current][1][] = $op;
            $segments[$current][2] = $segments[$current][2] || $ddl->needsRebuild($op);
        }

        return $segments;
    }

    /* ---------------------------------------------------------------- отчёты */

    /** @return array{files: list<array>, orphans: list<array>} */
    public function status(): array
    {
        $heads = $this->commits()->heads();
        $files = [];

        foreach ($this->migrator->declarative() as $e) {
            $key = $e['owner'] . '::' . $e['name'];
            $head = $heads[$key] ?? null;
            $hash = (string) sha1_file($e['file']);

            $files[] = [
                'owner' => $e['owner'],
                'name' => $e['name'],
                'state' => $head === null ? 'new' : ($head['hash'] === $hash ? 'applied' : 'changed'),
                'commit' => $head['id'] ?? null,
            ];
        }

        return [
            'files' => $files,
            'orphans' => array_map(static fn (array $o) => [
                'owner' => $o['row']['owner'], 'name' => $o['row']['migration'], 'commit' => $o['row']['id'],
            ], $this->orphans()),
        ];
    }

    /** @return list<array{id: int, owner: string, migration: string, action: string, batch: int, created_at: string, operations: list<Operation>}> */
    public function log(): array
    {
        return array_map(static fn (array $r) => [
            'id' => $r['id'],
            'owner' => $r['owner'],
            'migration' => $r['migration'],
            'action' => $r['action'],
            'batch' => $r['batch'],
            'created_at' => $r['created_at'],
            'operations' => array_map(Operation::fromArray(...), $r['operations']),
        ], $this->commits()->all());
    }

    /* --------------------------------------------------------------- helpers */

    /**
     * @param array<string, array{tables: array}> $contributions
     * @param array<string, array> $heads
     * @param list<string> $ignore
     */
    private function assertNobodyElseUses(string $table, string $key, array $contributions, array $heads, array $ignore = []): void
    {
        foreach ($contributions as $other => $c) {
            if ($other !== $key && isset($c['tables'][$table])) {
                throw new SchemaConflictException("Нельзя удалить таблицу [{$table}] из {$key}: в ней есть вклад {$other}.");
            }
        }

        foreach ($heads as $other => $h) {
            if ($other !== $key && !in_array($other, $ignore, true) && isset($h['snapshot']['tables'][$table])) {
                throw new SchemaConflictException("Нельзя удалить таблицу [{$table}] из {$key}: в ней есть вклад {$other}.");
            }
        }
    }

    /**
     * Создания таблиц идут первыми (фаза 1), сначала те, на которые ссылаются внешние ключи.
     *
     * @param list<Operation> $creates
     * @return list<Operation>
     */
    private function orderCreates(array $creates): array
    {
        $byTable = [];
        foreach ($creates as $op) {
            $byTable[$op->table] = $op;
        }

        $ordered = $visiting = [];
        $visit = function (string $table) use (&$visit, &$ordered, &$visiting, $byTable): void {
            if (isset($ordered[$table]) || isset($visiting[$table])) {
                return;
            }
            $visiting[$table] = true;
            foreach ($byTable[$table]->get('def')['foreign'] as $fk) {
                if ($fk['on'] !== $table && isset($byTable[$fk['on']])) {
                    $visit($fk['on']);
                }
            }
            $ordered[$table] = $byTable[$table];
        };

        foreach (array_keys($byTable) as $table) {
            $visit($table);
        }

        return array_values($ordered);
    }

    /**
     * @param list<Operation> $ops
     * @return list<Operation>
     */
    private function groupByTable(array $ops): array
    {
        $grouped = [];
        foreach ($ops as $op) {
            $grouped[$op->table][] = $op;
        }

        return array_merge(...array_values($grouped ?: [[]]));
    }
}
