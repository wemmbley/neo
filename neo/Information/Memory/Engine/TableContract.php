<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Engine;

use Generator;

/**
 * Хранилище демона: ключ → (байты значения, срок жизни). Срок — абсолютное unix-время, 0 — навсегда.
 *
 * Таблица не знает про сеть и формат значений. Просроченная запись для всех методов не существует
 * (и удаляется при обращении). Реализации не потокобезопасны: в демоне к таблице обращается один цикл событий.
 */
interface TableContract
{
    public function name(): string;

    /** @return array{0: string, 1: int}|null [значение, срок] */
    public function get(string $key): ?array;

    /** @throws \Neo\Information\Memory\Exceptions\MemoryFullException */
    public function set(string $key, string $value, int $expires = 0): void;

    /** Записать, только если ключа нет. @throws \Neo\Information\Memory\Exceptions\MemoryFullException */
    public function add(string $key, string $value, int $expires = 0): bool;

    public function delete(string $key): bool;

    /** Сменить срок жизни существующей записи. */
    public function setExpiry(string $key, int $expires): bool;

    public function count(): int;

    /** @return list<string> */
    public function keys(string $prefix = '', int $limit = 0): array;

    public function deletePrefix(string $prefix): int;

    /** Удалить просроченные записи, вернуть их число. */
    public function prune(): int;

    public function flush(): void;

    /**
     * Все живые записи (для снимка и диагностики).
     *
     * @return Generator<string, array{0: string, 1: int}>
     */
    public function entries(): Generator;

    /** @return array<string, int|string|bool> */
    public function stats(): array;

    public function close(): void;
}
