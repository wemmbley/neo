<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Storage;

/**
 * Хранилище в памяти процесса: максимально быстро, но сообщения не переживают перезапуск брокера.
 * Подходит для некритичных потоков и для тестов.
 */
final class MemoryBrokerStorage implements BrokerStorage
{
    private int $seq = 0;

    /** @var array<int, array{id: string, queue: string, payload: string, attempts: int, available_at: int, reserved_at: ?int}> */
    private array $messages = [];

    /** @var array<string, int> id => seq */
    private array $index = [];

    public function name(): string
    {
        return 'memory';
    }

    public function push(string $id, string $queue, string $payload, int $availableAt, int $now): void
    {
        $seq = ++$this->seq;
        $this->messages[$seq] = [
            'id' => $id,
            'queue' => $queue,
            'payload' => $payload,
            'attempts' => 0,
            'available_at' => $availableAt,
            'reserved_at' => null,
        ];
        $this->index[$id] = $seq;
    }

    public function reserve(array $queues, int $now): ?array
    {
        foreach ($queues as $queue) {
            foreach ($this->messages as $seq => $message) {
                if ($message['queue'] !== $queue || $message['reserved_at'] !== null || $message['available_at'] > $now) {
                    continue;
                }

                $this->messages[$seq]['reserved_at'] = $now;
                $this->messages[$seq]['attempts']++;

                return [
                    'id' => $message['id'],
                    'queue' => $message['queue'],
                    'payload' => $message['payload'],
                    'attempts' => $this->messages[$seq]['attempts'],
                ];
            }
        }

        return null;
    }

    public function ack(string $id): bool
    {
        $seq = $this->index[$id] ?? null;

        if ($seq === null) {
            return false;
        }

        unset($this->messages[$seq], $this->index[$id]);

        return true;
    }

    public function release(string $id, int $availableAt): bool
    {
        $seq = $this->index[$id] ?? null;

        if ($seq === null) {
            return false;
        }

        $this->messages[$seq]['reserved_at'] = null;
        $this->messages[$seq]['available_at'] = $availableAt;

        return true;
    }

    public function releaseMany(array $ids, int $availableAt): int
    {
        $count = 0;

        foreach ($ids as $id) {
            $this->release($id, $availableAt) && $count++;
        }

        return $count;
    }

    public function reclaimExpired(int $olderThan): int
    {
        $count = 0;

        foreach ($this->messages as $seq => $message) {
            if ($message['reserved_at'] !== null && $message['reserved_at'] <= $olderThan) {
                $this->messages[$seq]['reserved_at'] = null;
                $count++;
            }
        }

        return $count;
    }

    public function releaseAllReserved(): int
    {
        return $this->reclaimExpired(PHP_INT_MAX);
    }

    public function stats(int $now): array
    {
        $stats = [];

        foreach ($this->messages as $message) {
            $row = &$stats[$message['queue']];
            $row ??= ['ready' => 0, 'delayed' => 0, 'reserved' => 0];

            if ($message['reserved_at'] !== null) {
                $row['reserved']++;
            } elseif ($message['available_at'] > $now) {
                $row['delayed']++;
            } else {
                $row['ready']++;
            }

            unset($row);
        }

        return $stats;
    }

    public function purge(string $queue): int
    {
        $count = 0;

        foreach ($this->messages as $seq => $message) {
            if ($message['queue'] === $queue && $message['reserved_at'] === null) {
                unset($this->index[$message['id']], $this->messages[$seq]);
                $count++;
            }
        }

        return $count;
    }

    public function close(): void {}
}
