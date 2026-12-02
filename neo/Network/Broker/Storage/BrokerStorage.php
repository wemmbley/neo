<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Storage;

/**
 * Хранилище транспортных сообщений брокера: что лежит в очередях, что выдано потребителям.
 * Принадлежит процессу брокера и не связано с БД приложения.
 *
 * Время везде unix-секунды. Сервер однопоточный, поэтому реализациям не нужны блокировки.
 */
interface BrokerStorage
{
    public function name(): string;

    public function push(string $id, string $queue, string $payload, int $availableAt, int $now): void;

    /**
     * Выдаёт первое доступное сообщение из первой непустой очереди списка и помечает его выданным.
     *
     * @param list<string> $queues
     *
     * @return array{id: string, queue: string, payload: string, attempts: int}|null
     */
    public function reserve(array $queues, int $now): ?array;

    /** Потребитель подтвердил обработку: удалить. */
    public function ack(string $id): bool;

    /** Вернуть в очередь, доступно с $availableAt. */
    public function release(string $id, int $availableAt): bool;

    /**
     * @param list<string> $ids
     */
    public function releaseMany(array $ids, int $availableAt): int;

    /** Выданные раньше $olderThan сообщения (потребитель завис) снова становятся доступными. */
    public function reclaimExpired(int $olderThan): int;

    /** Все выданные становятся доступными (при старте брокера прежних потребителей уже нет). */
    public function releaseAllReserved(): int;

    /**
     * @return array<string, array{ready: int, delayed: int, reserved: int}>
     */
    public function stats(int $now): array;

    public function purge(string $queue): int;

    public function close(): void;
}
