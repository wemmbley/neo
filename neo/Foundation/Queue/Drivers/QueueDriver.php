<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Drivers;

use Neo\Foundation\Queue\ReservedJob;

/**
 * Хранилище очереди. Драйверы работают с готовым payload и ничего не знают про классы задач.
 */
interface QueueDriver
{
    /**
     * Кладёт задачу в очередь.
     *
     * @param int $delay Секунды до момента, когда задачу можно взять.
     *
     * @return string|int Идентификатор записи.
     */
    public function push(string $payload, string $queue, int $delay = 0): string|int;

    /**
     * Берёт одну доступную задачу из первой непустой очереди списка и закрепляет её за вызывающим.
     * Если задач нет, возвращает null.
     *
     * @param list<string> $queues Очереди по убыванию приоритета.
     * @param int          $wait   Сколько секунд можно ждать, если пусто (только для драйверов с waits() = true).
     */
    public function pop(array $queues, int $wait = 0): ?ReservedJob;

    /** Задача выполнена или окончательно провалена: удалить из очереди. */
    public function ack(ReservedJob $job): void;

    /** Вернуть задачу в очередь (повтор) через $delay секунд. */
    public function release(ReservedJob $job, int $delay = 0): void;

    /** Сколько задач ждёт в очереди. */
    public function size(string $queue): int;

    /** Удаляет все ожидающие задачи очереди. Возвращает их количество. */
    public function clear(string $queue): int;

    /**
     * true: pop($wait) сам ждёт появления задачи (long-poll), воркеру не нужно спать между опросами.
     */
    public function waits(): bool;

    /** Вызывается воркером-демоном один раз: можно держать соединение открытым. */
    public function daemon(): void;
}
