<?php

declare(strict_types=1);

namespace Neo\Network\Broker;

/**
 * Точка входа в брокер для приложения (фасад Broker).
 *
 *   Broker::push('reports', $payload);        // сообщение в очередь брокера
 *   Broker::publish('chat.7', '{"text":"hi"}');
 *   Broker::stats();                          // состояние очередей и соединений
 *   $client = Broker::client();               // свой клиент для pop/ack/subscribe
 *
 * Для задач (Job::dispatch) используйте соединение очереди `broker`: оно само кладёт задачи сюда.
 */
class BrokerManager
{
    /** @param array<string, mixed> $config app/Config/Broker.php */
    public function __construct(private readonly array $config) {}

    /** @return array<string, mixed> */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * Новый клиент. Закрывайте его после использования ($client->close()), если persistent = false.
     */
    public function client(bool $persistent = false): BrokerClient
    {
        $client = (array) ($this->config['client'] ?? []);

        return new BrokerClient(
            (string) ($this->config['host'] ?? '127.0.0.1'),
            (int) ($this->config['port'] ?? 9601),
            (string) ($this->config['token'] ?? ''),
            (float) ($client['connect_timeout'] ?? 2.0),
            (float) ($client['timeout'] ?? 5.0),
            $persistent,
        );
    }

    public function push(string $queue, string $payload, int $delay = 0): string
    {
        return $this->once(static fn (BrokerClient $c): string => $c->push($queue, $payload, $delay));
    }

    public function publish(string $topic, string $payload): int
    {
        return $this->once(static fn (BrokerClient $c): int => $c->publish($topic, $payload));
    }

    /** @return array<string, mixed> */
    public function stats(): array
    {
        return $this->once(static fn (BrokerClient $c): array => $c->stats());
    }

    public function ping(): bool
    {
        return $this->once(static fn (BrokerClient $c): bool => $c->ping());
    }

    /**
     * @template T
     * @param callable(BrokerClient): T $operation
     * @return T
     */
    private function once(callable $operation): mixed
    {
        $client = $this->client();

        try {
            return $operation($client);
        } finally {
            $client->close();
        }
    }
}
