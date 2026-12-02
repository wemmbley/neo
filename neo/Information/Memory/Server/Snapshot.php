<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Server;

use Neo\Information\Memory\Engine\Structures;
use Neo\Information\Memory\Engine\TableContract;
use PDO;
use Throwable;

/**
 * Состояние и журнал демона в локальном sqlite-файле (на случай аварии сервера).
 *
 *   memory_entries(key BLOB PK, value BLOB, expires_at, updated_at)   состояние
 *   memory_structs(key BLOB PK, type, data BLOB, expires_at, updated_at) хеши, множества, sorted set (целиком)
 *   memory_log(id, at, level, message)                                 журнал событий демона
 *
 * Пишет только демон, одним писателем и пакетно (раз в минуту, одной транзакцией): в снимок попадают
 * только изменённые ключи. Любая ошибка гасится и запоминается: проблемы диска не должны ронять кэш.
 * Записи старше retention дней чистятся {@see cleanup()}: демоном по таймеру или `php cli memory:prune` по cron.
 */
final class Snapshot
{
    private ?PDO $pdo = null;

    private ?string $error = null;

    /** @var list<array{0: int, 1: string, 2: string}> */
    private array $logBuffer = [];

    public function __construct(private readonly string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    public function lastError(): ?string
    {
        return $this->error;
    }

    public function available(): bool
    {
        return $this->connection() !== null;
    }

    /**
     * Записать изменения: ключи, которых уже нет в таблице, удаляются из снимка.
     *
     * @param list<string> $keys
     * @return int число затронутых строк
     */
    public function write(TableContract $table, array $keys, bool $flushed, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return 0;
        }

        $now ??= time();
        $rows = 0;

        try {
            $pdo->beginTransaction();

            if ($flushed) {
                $pdo->exec('DELETE FROM memory_entries');
            }

            $upsert = $pdo->prepare('INSERT OR REPLACE INTO memory_entries (key, value, expires_at, updated_at) VALUES (?, ?, ?, ?)');
            $delete = $pdo->prepare('DELETE FROM memory_entries WHERE key = ?');

            foreach ($keys as $key) {
                $item = $table->get($key);

                if ($item === null) {
                    $delete->bindValue(1, $key, PDO::PARAM_LOB);
                    $delete->execute();
                } else {
                    $upsert->bindValue(1, $key, PDO::PARAM_LOB);
                    $upsert->bindValue(2, $item[0], PDO::PARAM_LOB);
                    $upsert->bindValue(3, $item[1], PDO::PARAM_INT);
                    $upsert->bindValue(4, $now, PDO::PARAM_INT);
                    $upsert->execute();
                }

                $rows++;
            }

            $this->flushLogsInTransaction($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $this->fail($e);

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return 0;
        }

        return $rows;
    }

    /**
     * Полный дамп таблицы (когда снимка ещё нет или после --rebuild).
     */
    public function writeAll(TableContract $table, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return 0;
        }

        $now ??= time();
        $rows = 0;

        try {
            $pdo->beginTransaction();
            $pdo->exec('DELETE FROM memory_entries');
            $insert = $pdo->prepare('INSERT INTO memory_entries (key, value, expires_at, updated_at) VALUES (?, ?, ?, ?)');

            foreach ($table->entries() as $key => [$value, $expires]) {
                $insert->bindValue(1, $key, PDO::PARAM_LOB);
                $insert->bindValue(2, $value, PDO::PARAM_LOB);
                $insert->bindValue(3, $expires, PDO::PARAM_INT);
                $insert->bindValue(4, $now, PDO::PARAM_INT);
                $insert->execute();
                $rows++;
            }

            $this->flushLogsInTransaction($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $this->fail($e);

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return 0;
        }

        return $rows;
    }

    /**
     * Поднять состояние из снимка в таблицу. Просроченное пропускается.
     */
    public function restoreInto(TableContract $table, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return 0;
        }

        $now ??= time();
        $restored = 0;

        try {
            $statement = $pdo->prepare('SELECT key, value, expires_at FROM memory_entries WHERE expires_at = 0 OR expires_at > ?');
            $statement->execute([$now]);

            while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                $table->set((string) $row[0], (string) $row[1], (int) $row[2]);
                $restored++;
            }
        } catch (Throwable $e) {
            $this->fail($e);
        }

        return $restored;
    }

    /**
     * Записать изменённые структуры целиком (каждая одной строкой); исчезнувшие удаляются.
     *
     * @param array{flushed: bool, keys: list<string>} $dirty
     */
    public function writeStructures(Structures $structures, array $dirty, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null || (!$dirty['flushed'] && $dirty['keys'] === [])) {
            return 0;
        }

        $now ??= time();
        $rows = 0;

        try {
            $pdo->beginTransaction();

            if ($dirty['flushed']) {
                $pdo->exec('DELETE FROM memory_structs');
            }

            $upsert = $pdo->prepare('INSERT OR REPLACE INTO memory_structs (key, type, data, expires_at, updated_at) VALUES (?, ?, ?, ?, ?)');
            $delete = $pdo->prepare('DELETE FROM memory_structs WHERE key = ?');

            foreach ($dirty['keys'] as $key) {
                $export = $structures->export($key);

                if ($export === null) {
                    $delete->bindValue(1, $key, PDO::PARAM_LOB);
                    $delete->execute();
                } else {
                    $upsert->bindValue(1, $key, PDO::PARAM_LOB);
                    $upsert->bindValue(2, $export[0]);
                    $upsert->bindValue(3, serialize($export[1]), PDO::PARAM_LOB);
                    $upsert->bindValue(4, $export[2], PDO::PARAM_INT);
                    $upsert->bindValue(5, $now, PDO::PARAM_INT);
                    $upsert->execute();
                }

                $rows++;
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $this->fail($e);

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            return 0;
        }

        return $rows;
    }

    /** Поднять структуры из снимка (просроченные пропускаются). */
    public function restoreStructures(Structures $structures, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return 0;
        }

        $now ??= time();
        $restored = 0;

        try {
            $statement = $pdo->prepare('SELECT key, type, data, expires_at FROM memory_structs WHERE expires_at = 0 OR expires_at > ?');
            $statement->execute([$now]);

            while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                # allowed_classes=false: в снимке только скаляры и массивы, объекты не допускаются.
                $data = @unserialize((string) $row[2], ['allowed_classes' => false]);

                if (is_array($data)) {
                    $structures->import((string) $row[0], (string) $row[1], $data, (int) $row[3]);
                    $restored++;
                }
            }
        } catch (Throwable $e) {
            $this->fail($e);
        }

        return $restored;
    }

    /**
     * Чистка структур в снимке: просроченные удаляются, старше срока — тоже, если их уже нет в памяти
     * (живые освежаются при следующем снимке).
     *
     * @return int сколько строк удалено
     */
    public function cleanupStructures(Structures $structures, int $retentionDays, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return 0;
        }

        $now ??= time();
        $removed = 0;

        try {
            $removed += $pdo->exec('DELETE FROM memory_structs WHERE expires_at > 0 AND expires_at <= ' . $now);

            if ($retentionDays > 0) {
                $statement = $pdo->prepare('SELECT key FROM memory_structs WHERE updated_at < ?');
                $statement->execute([$now - $retentionDays * 86400]);
                $delete = $pdo->prepare('DELETE FROM memory_structs WHERE key = ?');

                foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $key) {
                    if ($structures->has((string) $key)) {
                        $structures->touch((string) $key);

                        continue;
                    }

                    $delete->bindValue(1, $key, PDO::PARAM_LOB);
                    $delete->execute();
                    $removed++;
                }
            }
        } catch (Throwable $e) {
            $this->fail($e);
        }

        return $removed;
    }

    public function count(): int
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return 0;
        }

        try {
            return (int) $pdo->query('SELECT COUNT(*) FROM memory_entries')->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    // ── Журнал ─────────────────────────────────────────────

    public function log(string $level, string $message, ?int $now = null): void
    {
        $this->logBuffer[] = [$now ?? time(), $level, $message];

        if (count($this->logBuffer) > 1000) {
            array_shift($this->logBuffer);
        }
    }

    /** Записать накопленный журнал сразу (старт, остановка). */
    public function flushLog(): void
    {
        $pdo = $this->connection();

        if ($pdo === null || $this->logBuffer === []) {
            return;
        }

        try {
            $pdo->beginTransaction();
            $this->flushLogsInTransaction($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $this->fail($e);

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /**
     * @return list<array{id: int, at: int, level: string, message: string}>
     */
    public function recentLog(int $limit = 50): array
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return [];
        }

        try {
            $statement = $pdo->prepare('SELECT id, at, level, message FROM memory_log ORDER BY id DESC LIMIT ?');
            $statement->bindValue(1, max(1, $limit), PDO::PARAM_INT);
            $statement->execute();

            return array_map(
                static fn (array $r): array => ['id' => (int) $r['id'], 'at' => (int) $r['at'], 'level' => (string) $r['level'], 'message' => (string) $r['message']],
                $statement->fetchAll(PDO::FETCH_ASSOC),
            );
        } catch (Throwable) {
            return [];
        }
    }

    // ── Очистка ────────────────────────────────────────────

    /**
     * Удалить из снимка просроченные ключи и журнал старше $retentionDays.
     * Ключи состояния старше срока возвращаются списком кандидатов: демон сам решит,
     * живы ли они (живые перезаписываются свежей меткой, мёртвые удаляются).
     *
     * @return array{expired: int, log: int, stale: list<string>}
     */
    public function cleanup(int $retentionDays, ?int $now = null): array
    {
        $result = ['expired' => 0, 'log' => 0, 'stale' => []];
        $pdo = $this->connection();

        if ($pdo === null) {
            return $result;
        }

        $now ??= time();

        try {
            $statement = $pdo->prepare('DELETE FROM memory_entries WHERE expires_at > 0 AND expires_at <= ?');
            $statement->execute([$now]);
            $result['expired'] = $statement->rowCount();

            if ($retentionDays > 0) {
                $cutoff = $now - $retentionDays * 86400;

                $statement = $pdo->prepare('DELETE FROM memory_log WHERE at < ?');
                $statement->execute([$cutoff]);
                $result['log'] = $statement->rowCount();

                $statement = $pdo->prepare('SELECT key FROM memory_entries WHERE updated_at < ?');
                $statement->execute([$cutoff]);
                $result['stale'] = array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
            }
        } catch (Throwable $e) {
            $this->fail($e);
        }

        return $result;
    }

    /**
     * Удалить ключи из снимка без опроса демона (его нет): всё, что старше срока, считается мёртвым.
     */
    public function dropStale(int $retentionDays, ?int $now = null): int
    {
        $pdo = $this->connection();

        if ($pdo === null || $retentionDays <= 0) {
            return 0;
        }

        try {
            $statement = $pdo->prepare('DELETE FROM memory_entries WHERE updated_at < ?');
            $statement->execute([($now ?? time()) - $retentionDays * 86400]);

            return $statement->rowCount();
        } catch (Throwable $e) {
            $this->fail($e);

            return 0;
        }
    }

    /** @param list<string> $keys */
    public function forget(array $keys): void
    {
        $pdo = $this->connection();

        if ($pdo === null || $keys === []) {
            return;
        }

        try {
            $pdo->beginTransaction();
            $delete = $pdo->prepare('DELETE FROM memory_entries WHERE key = ?');

            foreach ($keys as $key) {
                $delete->bindValue(1, $key, PDO::PARAM_LOB);
                $delete->execute();
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $this->fail($e);

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    public function close(): void
    {
        $this->flushLog();
        $this->pdo = null;
    }

    // ── Внутренности ───────────────────────────────────────

    private function flushLogsInTransaction(PDO $pdo): void
    {
        if ($this->logBuffer === []) {
            return;
        }

        $insert = $pdo->prepare('INSERT INTO memory_log (at, level, message) VALUES (?, ?, ?)');

        foreach ($this->logBuffer as [$at, $level, $message]) {
            $insert->execute([$at, $level, $message]);
        }

        $this->logBuffer = [];
    }

    private function fail(Throwable $e): void
    {
        $this->error = $e->getMessage();
    }

    private function connection(): ?PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        if ($this->error !== null && !extension_loaded('pdo_sqlite')) {
            return null;
        }

        try {
            if (!extension_loaded('pdo_sqlite')) {
                throw new \RuntimeException('расширение pdo_sqlite не загружено');
            }

            $directory = dirname($this->path);

            if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new \RuntimeException("не удалось создать папку {$directory}");
            }

            $pdo = new PDO('sqlite:' . $this->path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA synchronous = NORMAL');
            $pdo->exec('PRAGMA busy_timeout = 2000');
            $pdo->exec('CREATE TABLE IF NOT EXISTS memory_entries (key BLOB PRIMARY KEY, value BLOB NOT NULL, expires_at INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL) WITHOUT ROWID');
            $pdo->exec('CREATE INDEX IF NOT EXISTS memory_entries_updated ON memory_entries (updated_at)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS memory_structs (key BLOB PRIMARY KEY, type TEXT NOT NULL, data BLOB NOT NULL, expires_at INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL) WITHOUT ROWID');
            $pdo->exec('CREATE TABLE IF NOT EXISTS memory_log (id INTEGER PRIMARY KEY AUTOINCREMENT, at INTEGER NOT NULL, level TEXT NOT NULL, message TEXT NOT NULL)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS memory_log_at ON memory_log (at)');

            return $this->pdo = $pdo;
        } catch (Throwable $e) {
            $this->fail($e);

            return null;
        }
    }
}
