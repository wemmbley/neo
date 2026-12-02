<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Storage;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Постоянное хранилище брокера в собственном файле SQLite (по умолчанию app/Storage/Broker/broker.sqlite).
 *
 * Файл принадлежит только процессу брокера и не смешивается с БД приложения: транспортные сообщения
 * (быстрые, короткоживущие, много записей) не раздувают бизнес-базу и не делят с ней блокировки.
 * Режим WAL: запись не блокирует чтение, сообщения переживают перезапуск и падение процесса.
 */
final class SqliteBrokerStorage implements BrokerStorage
{
    private PDO $pdo;

    /** @var array<string, PDOStatement> */
    private array $statements = [];

    private string $path;

    /**
     * @param string $synchronous NORMAL (быстро, безопасно при падении процесса) или FULL (безопасно и при потере питания)
     */
    public function __construct(string $path, string $synchronous = 'NORMAL')
    {
        $this->path = $path;
        $directory = dirname($path);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Не удалось создать папку хранилища брокера: {$directory}");
        }

        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $synchronous = strtoupper($synchronous) === 'FULL' ? 'FULL' : 'NORMAL';

        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec("PRAGMA synchronous = {$synchronous}");
        $this->pdo->exec('PRAGMA busy_timeout = 5000');

        $this->pdo->exec('CREATE TABLE IF NOT EXISTS broker_messages (
            seq INTEGER PRIMARY KEY AUTOINCREMENT,
            id TEXT NOT NULL UNIQUE,
            queue TEXT NOT NULL,
            payload TEXT NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            available_at INTEGER NOT NULL,
            reserved_at INTEGER NULL,
            created_at INTEGER NOT NULL
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS broker_messages_ready ON broker_messages (queue, reserved_at, available_at, seq)');
    }

    public function name(): string
    {
        return 'sqlite:' . $this->path;
    }

    public function push(string $id, string $queue, string $payload, int $availableAt, int $now): void
    {
        $this->run(
            'INSERT INTO broker_messages (id, queue, payload, attempts, available_at, reserved_at, created_at) VALUES (?, ?, ?, 0, ?, NULL, ?)',
            [$id, $queue, $payload, $availableAt, $now],
        );
    }

    public function reserve(array $queues, int $now): ?array
    {
        foreach ($queues as $queue) {
            $select = $this->run(
                'SELECT seq, id, queue, payload, attempts FROM broker_messages WHERE queue = ? AND reserved_at IS NULL AND available_at <= ? ORDER BY seq LIMIT 1',
                [$queue, $now],
            );
            $row = $select->fetch();
            $select->closeCursor(); // курсор не должен держать чтение открытым до следующего вызова

            if ($row === false) {
                continue;
            }

            $this->run('UPDATE broker_messages SET reserved_at = ?, attempts = attempts + 1 WHERE seq = ?', [$now, $row['seq']]);

            return [
                'id' => (string) $row['id'],
                'queue' => (string) $row['queue'],
                'payload' => (string) $row['payload'],
                'attempts' => (int) $row['attempts'] + 1,
            ];
        }

        return null;
    }

    public function ack(string $id): bool
    {
        return $this->run('DELETE FROM broker_messages WHERE id = ?', [$id])->rowCount() > 0;
    }

    public function release(string $id, int $availableAt): bool
    {
        return $this->run(
            'UPDATE broker_messages SET reserved_at = NULL, available_at = ? WHERE id = ?',
            [$availableAt, $id],
        )->rowCount() > 0;
    }

    public function releaseMany(array $ids, int $availableAt): int
    {
        if ($ids === []) {
            return 0;
        }

        $count = 0;
        $this->pdo->beginTransaction();

        try {
            foreach ($ids as $id) {
                $this->release($id, $availableAt) && $count++;
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return $count;
    }

    public function reclaimExpired(int $olderThan): int
    {
        return $this->run(
            'UPDATE broker_messages SET reserved_at = NULL WHERE reserved_at IS NOT NULL AND reserved_at <= ?',
            [$olderThan],
        )->rowCount();
    }

    public function releaseAllReserved(): int
    {
        return $this->run('UPDATE broker_messages SET reserved_at = NULL WHERE reserved_at IS NOT NULL')->rowCount();
    }

    public function stats(int $now): array
    {
        $rows = $this->run(
            'SELECT queue,
                SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END) AS ready,
                SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END) AS delayed,
                SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) AS reserved
             FROM broker_messages GROUP BY queue',
            [$now, $now],
        )->fetchAll();

        $stats = [];

        foreach ($rows as $row) {
            $stats[(string) $row['queue']] = [
                'ready' => (int) $row['ready'],
                'delayed' => (int) $row['delayed'],
                'reserved' => (int) $row['reserved'],
            ];
        }

        return $stats;
    }

    public function purge(string $queue): int
    {
        return $this->run('DELETE FROM broker_messages WHERE queue = ? AND reserved_at IS NULL', [$queue])->rowCount();
    }

    public function close(): void
    {
        $this->statements = [];
    }

    /** @param list<mixed> $bindings */
    private function run(string $sql, array $bindings = []): PDOStatement
    {
        $statement = $this->statements[$sql] ??= $this->pdo->prepare($sql);
        $statement->execute($bindings);

        return $statement;
    }
}
