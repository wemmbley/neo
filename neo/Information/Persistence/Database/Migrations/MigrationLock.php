<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Migrations;

use Closure;
use Neo\Information\Persistence\Database\Connection;
use Neo\Information\Persistence\Database\Exceptions\DatabaseException;

/**
 * Взаимное исключение для команд, меняющих схему (migrate, migrate:rollback, migrate:fresh, migrate:purge).
 *
 * Два уровня:
 *  - файл-замок (flock) защищает от параллельного запуска на одной машине, в том числе для sqlite;
 *  - MySQL GET_LOCK защищает от параллельного запуска с разных серверов при деплое.
 * Оба замка снимает сама ОС / сервер при падении процесса, «зависшего» замка не бывает.
 */
final class MigrationLock
{
    /** @param int $wait сколько секунд ждать освобождения, 0 = не ждать */
    public function __construct(
        private readonly Connection $connection,
        private readonly int $wait = 60,
    ) {}

    /**
     * @template T
     * @param Closure(): T $callback
     * @param (Closure(string): void)|null $onWait вызывается один раз, если замок занят и мы ждём
     * @return T
     */
    public function run(Closure $callback, ?Closure $onWait = null): mixed
    {
        $handle = $this->acquireFile($onWait);

        try {
            $this->acquireServer($onWait);

            try {
                return $callback();
            } finally {
                $this->releaseServer();
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function key(): string
    {
        $c = $this->connection->config;

        return substr(sha1(implode('|', [
            $this->connection->driver(),
            (string) ($c['host'] ?? ''),
            (string) ($c['port'] ?? ''),
            (string) ($c['database'] ?? ''),
        ])), 0, 16);
    }

    /** @return resource */
    private function acquireFile(?Closure $onWait)
    {
        $dir = base_path('app/Storage/Private/locks');

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new DatabaseException("Не удалось создать папку замков миграций: {$dir}");
        }

        $handle = fopen($dir . '/migrate-' . $this->key() . '.lock', 'c');

        if ($handle === false) {
            throw new DatabaseException('Не удалось открыть файл замка миграций.');
        }

        $deadline = microtime(true) + $this->wait;
        $notified = false;

        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($handle);

                throw $this->busy();
            }

            if (!$notified) {
                $notified = true;
                $onWait && $onWait('Другая миграция уже выполняется, жду освобождения...');
            }

            usleep(200_000);
        }

        return $handle;
    }

    private function acquireServer(?Closure $onWait): void
    {
        if ($this->connection->driver() !== 'mysql') {
            return;
        }

        $row = $this->connection->selectOne('select get_lock(?, ?) as locked', [$this->serverName(), $this->wait]);

        if ((int) ($row['locked'] ?? 0) !== 1) {
            throw $this->busy();
        }
    }

    private function releaseServer(): void
    {
        if ($this->connection->driver() !== 'mysql') {
            return;
        }

        try {
            $this->connection->selectOne('select release_lock(?) as released', [$this->serverName()]);
        } catch (\Throwable) {
            # Соединение потеряно: сервер снимает GET_LOCK сам.
        }
    }

    private function serverName(): string
    {
        return 'neo_migrate_' . $this->key();
    }

    private function busy(): DatabaseException
    {
        return new DatabaseException("Другая миграция выполняется дольше {$this->wait} с. Повторите позже.");
    }
}
