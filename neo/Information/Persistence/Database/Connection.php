<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database;

use Closure;
use Neo\Diagnostic\DebugBar\DebugBar;
use Neo\Information\Persistence\Database\Exceptions\QueryException;
use Neo\Information\Persistence\Database\Query\Builder;
use Neo\Information\Persistence\Database\Query\Grammar;
use Neo\Information\Persistence\Database\Query\Raw;
use Neo\Information\Persistence\Database\Schema\SchemaBuilder;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Одно соединение: PDO + грамматика + транзакции (с savepoint для вложенных).
 */
class Connection
{
    private int $transactions = 0;

    /** Связь с сервером потеряна: соединение нельзя возвращать в пул, его нужно закрыть. */
    private bool $broken = false;

    /** @var list<Closure(string, array, float): void> */
    private array $listeners = [];

    public function __construct(
        private readonly PDO $pdo,
        public readonly array $config,
        public readonly string $name,
        public readonly Grammar $grammar,
    ) {}

    public function driver(): string
    {
        return (string) $this->config['driver'];
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function table(string $table): Builder
    {
        return new Builder($this, $this->withPrefix($table));
    }

    public function schema(): SchemaBuilder
    {
        return new SchemaBuilder($this);
    }

    public function raw(string $value): Raw
    {
        return new Raw($value);
    }

    public function withPrefix(string $table): string
    {
        $prefix = (string) ($this->config['prefix'] ?? '');

        return $prefix !== '' && !str_starts_with($table, $prefix) ? $prefix . $table : $table;
    }

    public function listen(Closure $listener): void
    {
        $this->listeners[] = $listener;
    }

    public function isBroken(): bool
    {
        return $this->broken;
    }

    /**
     * Возвращает соединение в чистое состояние перед следующим запросом (пул, долгоживущий воркер):
     * откатывает незавершённую транзакцию и забывает слушателей запроса. Транзакция не может
     * пережить запрос.
     */
    public function reset(): void
    {
        try {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } catch (PDOException) {
            $this->broken = true;
        }

        $this->transactions = 0;
        $this->listeners = [];
    }

    /** Живое ли соединение: дешёвый ping для проверки после простоя в пуле. */
    public function ping(): bool
    {
        try {
            $this->pdo->query('SELECT 1')?->closeCursor();

            return true;
        } catch (PDOException) {
            $this->broken = true;

            return false;
        }
    }

    # ------------------------------------------------------------------ SQL

    /** @return array<int, array<string, mixed>> */
    public function select(string $sql, array $bindings = []): array
    {
        return $this->run($sql, $bindings, static fn (PDOStatement $s) => $s->fetchAll());
    }

    public function selectOne(string $sql, array $bindings = []): ?array
    {
        return $this->select($sql, $bindings)[0] ?? null;
    }

    public function statement(string $sql, array $bindings = []): bool
    {
        return $this->run($sql, $bindings, static fn () => true);
    }

    public function affectingStatement(string $sql, array $bindings = []): int
    {
        return $this->run($sql, $bindings, static fn (PDOStatement $s) => $s->rowCount());
    }

    public function insert(string $sql, array $bindings = []): bool
    {
        return $this->statement($sql, $bindings);
    }

    public function update(string $sql, array $bindings = []): int
    {
        return $this->affectingStatement($sql, $bindings);
    }

    public function delete(string $sql, array $bindings = []): int
    {
        return $this->affectingStatement($sql, $bindings);
    }

    public function unprepared(string $sql): bool
    {
        return $this->run($sql, [], fn () => $this->pdo->exec($sql) !== false, prepare: false);
    }

    public function lastInsertId(): string
    {
        return (string) $this->pdo->lastInsertId();
    }

    private function run(string $sql, array $bindings, Closure $callback, bool $prepare = true): mixed
    {
        $start = microtime(true);

        try {
            if (!$prepare) {
                $result = $callback(null);
            } else {
                $stmt = $this->pdo->prepare($sql);
                $this->bind($stmt, $bindings);
                $stmt->execute();
                $result = $callback($stmt);
            }
        } catch (PDOException $e) {
            if ($this->lostConnection($e)) {
                $this->broken = true;
            }

            $failure = new QueryException($sql, $bindings, $e);

            if (DebugBar::$on) {
                DebugBar::query($sql, $bindings, (microtime(true) - $start) * 1000, $this->name, $this->driver(), $failure);
            }

            throw $failure;
        }

        $ms = (microtime(true) - $start) * 1000;

        if (DebugBar::$on) {
            DebugBar::query($sql, $bindings, $ms, $this->name, $this->driver());
        }

        foreach ($this->listeners as $l) {
            $l($sql, $bindings, $ms);
        }

        return $result;
    }

    /** MySQL: 2006 «server has gone away», 2013 «lost connection»; ещё типичные тексты обрыва. */
    private function lostConnection(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);

        if ($code === 2006 || $code === 2013) {
            return true;
        }

        $message = strtolower($e->getMessage());

        foreach (['server has gone away', 'lost connection', 'broken pipe', 'error while sending', 'is dead or not enabled'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function bind(PDOStatement $stmt, array $bindings): void
    {
        foreach (array_values($bindings) as $i => $value) {
            # Объекты PDO не принимает: приводим к скаляру до выбора типа.
            $value = match (true) {
                $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \Stringable => (string) $value,
                is_array($value) => throw new \InvalidArgumentException('Массив нельзя передать параметром SQL (для IN используйте whereIn).'),
                default => $value,
            };

            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };

            $stmt->bindValue($i + 1, $value, $type);
        }
    }

    # ---------------------------------------------------------- transactions

    public function beginTransaction(): void
    {
        if ($this->transactions === 0) {
            $this->pdo->beginTransaction();
        } else {
            $this->pdo->exec('SAVEPOINT neo_trans_' . $this->transactions);
        }

        DebugBar::$on && DebugBar::transaction($this->transactions === 0 ? 'BEGIN' : 'SAVEPOINT', $this->name);

        $this->transactions++;
    }

    public function commit(): void
    {
        if ($this->transactions === 0) {
            return;
        }

        $this->transactions--;

        if ($this->transactions === 0) {
            $this->pdo->commit();
        } else {
            $this->pdo->exec('RELEASE SAVEPOINT neo_trans_' . $this->transactions);
        }

        DebugBar::$on && DebugBar::transaction($this->transactions === 0 ? 'COMMIT' : 'RELEASE', $this->name);
    }

    public function rollBack(): void
    {
        if ($this->transactions === 0) {
            return;
        }

        $this->transactions--;

        if ($this->transactions === 0) {
            $this->pdo->rollBack();
        } else {
            $this->pdo->exec('ROLLBACK TO SAVEPOINT neo_trans_' . $this->transactions);
        }

        DebugBar::$on && DebugBar::transaction($this->transactions === 0 ? 'ROLLBACK' : 'ROLLBACK TO', $this->name);
    }

    public function transactionLevel(): int
    {
        return $this->transactions;
    }

    /**
     * Выполняет колбэк в транзакции. Откат при исключении, фиксация при успехе.
     *
     * `$attempts` > 1: если внешняя транзакция откатилась из-за дедлока (MySQL 1213 / SQLSTATE 40001),
     * колбэк выполняется заново. Побочные эффекты вне БД внутри колбэка при этом повторятся.
     * Вложенные транзакции не повторяются: при дедлоке сервер откатывает всю транзакцию целиком,
     * поэтому повторить можно только внешнюю. Если число попыток не задано, берётся ключ
     * `transaction_attempts` конфига соединения (по умолчанию 1, как раньше).
     *
     * @template T
     * @param Closure(self): T $callback
     * @return T
     */
    public function transaction(Closure $callback, ?int $attempts = null): mixed
    {
        $attempts = max(1, $attempts ?? (int) ($this->config['transaction_attempts'] ?? 1));

        for ($attempt = 1; ; $attempt++) {
            $this->beginTransaction();

            try {
                $result = $callback($this);
            } catch (Throwable $e) {
                try {
                    $this->rollBack();
                } catch (Throwable) {
                    # Откат мог упасть из-за разорванного соединения или неявного коммита DDL: пользователю важна исходная ошибка.
                    $this->transactions = 0;
                }

                if ($attempt < $attempts && $this->transactions === 0 && $this->causedByDeadlock($e)) {
                    usleep(random_int(500, 3000) * $attempt); # разводим конкурирующие повторы

                    continue;
                }

                throw $e;
            }

            $this->commit();

            return $result;
        }
    }

    /** Дедлок: код MySQL 1213 или SQLSTATE 40001 (в самом исключении или в его причине). */
    private function causedByDeadlock(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof PDOException) {
                if ((int) ($current->errorInfo[1] ?? 0) === 1213 || (string) ($current->errorInfo[0] ?? '') === '40001') {
                    return true;
                }
            }

            if (stripos($current->getMessage(), 'deadlock found') !== false) {
                return true;
            }
        }

        return false;
    }
}
