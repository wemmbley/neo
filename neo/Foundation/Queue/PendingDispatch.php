<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use DateInterval;
use DateTimeInterface;

/**
 * Цепочка настройки задачи перед отправкой. Задача уходит в очередь сама,
 * когда объект уничтожается (как в Laravel), либо явным `->send()`.
 */
final class PendingDispatch
{
    private bool $sent = false;

    public function __construct(private readonly Job $job) {}

    public function onConnection(?string $connection): self
    {
        $this->job->connection = $connection;

        return $this;
    }

    public function onQueue(?string $queue): self
    {
        $this->job->queue = $queue;

        return $this;
    }

    /** Секунды, DateInterval или момент времени. */
    public function delay(int|DateInterval|DateTimeInterface $delay): self
    {
        $this->job->delay = QueueManager::seconds($delay);

        return $this;
    }

    public function tries(int $tries): self
    {
        $this->job->tries = $tries;

        return $this;
    }

    /** Отправляет сразу и возвращает идентификатор записи в очереди. */
    public function send(): string|int
    {
        $this->sent = true;

        return kernel(QueueManager::class)->dispatch($this->job);
    }

    public function __destruct()
    {
        if (!$this->sent) {
            $this->send();
        }
    }
}
