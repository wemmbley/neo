<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Drivers;

use Neo\Foundation\Queue\ReservedJob;
use Neo\Network\Broker\BrokerClient;
use Neo\Network\Broker\BrokerManager;

/**
 * Драйвер «broker»: задачи хранит и выдаёт собственный брокер сообщений (`php cli serve:broker`).
 *
 * Обычный процесс (HTTP-запрос) открывает соединение на одну операцию и закрывает его: так безопасно
 * при корутинах Swoole. Воркер-демон вызывает daemon() и держит одно постоянное соединение: pop()
 * ждёт задачу на стороне брокера (long-poll), задержки между опросами нет.
 */
final class BrokerQueue implements QueueDriver
{
    private ?BrokerClient $persistent = null;

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly BrokerManager $broker,
        private readonly array $config = [],
    ) {}

    public function push(string $payload, string $queue, int $delay = 0): string|int
    {
        return $this->call(static fn (BrokerClient $c) => $c->push($queue, $payload, $delay));
    }

    public function pop(array $queues, int $wait = 0): ?ReservedJob
    {
        $message = $this->call(static fn (BrokerClient $c) => $c->pop($queues, $wait));

        if ($message === null) {
            return null;
        }

        return new ReservedJob($message['id'], (string) $message['queue'], (string) $message['payload'], (int) $message['attempts']);
    }

    public function ack(ReservedJob $job): void
    {
        $this->call(static fn (BrokerClient $c) => $c->ack((string) $job->id));
    }

    public function release(ReservedJob $job, int $delay = 0): void
    {
        $this->call(static fn (BrokerClient $c) => $c->nack((string) $job->id, $delay));
    }

    public function size(string $queue): int
    {
        $stats = $this->call(static fn (BrokerClient $c) => $c->stats());

        return (int) ($stats['queues'][$queue]['ready'] ?? 0);
    }

    public function clear(string $queue): int
    {
        return $this->call(static fn (BrokerClient $c) => $c->purge($queue));
    }

    public function waits(): bool
    {
        return true;
    }

    public function daemon(): void
    {
        $this->persistent = $this->broker->client(persistent: true);
    }

    /**
     * @template T
     * @param callable(BrokerClient): T $operation
     * @return T
     */
    private function call(callable $operation): mixed
    {
        if ($this->persistent !== null) {
            return $operation($this->persistent);
        }

        $client = $this->broker->client();

        try {
            return $operation($client);
        } finally {
            $client->close();
        }
    }
}
