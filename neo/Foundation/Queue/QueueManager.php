<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Queue\Drivers\BrokerQueue;
use Neo\Foundation\Queue\Drivers\DatabaseQueue;
use Neo\Foundation\Queue\Drivers\QueueDriver;
use Neo\Foundation\Queue\Drivers\SyncQueue;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Network\Broker\BrokerManager;

/**
 * Менеджер очередей: соединения, отправка задач, хранилище упавших задач.
 *
 *   Queue::push(new SendInvoice(42));                       // или SendInvoice::dispatch(42)
 *   Queue::later(60, new SendInvoice(42));
 *   Queue::connection('broker')->size('default');
 *   Queue::extend('redis', fn (array $config, QueueManager $q) => new RedisQueue($config));
 *
 * Соединения описаны в app/Config/Queue.php, по умолчанию берётся QUEUE_CONNECTION.
 */
class QueueManager
{
    /** @var array<string, QueueDriver> */
    private array $drivers = [];

    /** @var array<string, Closure> */
    private array $extensions = [];

    private ?FailedJobRepository $failed = null;

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly ServiceContainer $container,
    ) {}

    public function getDefaultConnection(): string
    {
        return (string) ($this->config['default'] ?? 'sync');
    }

    public function connection(?string $name = null): QueueDriver
    {
        $name ??= $this->getDefaultConnection();

        return $this->drivers[$name] ??= $this->resolve($name);
    }

    /** @return array<string, mixed> */
    public function connectionConfig(?string $name = null): array
    {
        $name ??= $this->getDefaultConnection();
        $config = $this->config['connections'][$name] ?? null;

        if (!is_array($config)) {
            throw new InvalidArgumentException("Соединение очереди [{$name}] не настроено (app/Config/Queue.php).");
        }

        return $config;
    }

    /** Название очереди по умолчанию для соединения. */
    public function defaultQueue(?string $connection = null): string
    {
        return (string) ($this->connectionConfig($connection)['queue'] ?? 'default');
    }

    /**
     * Отправляет задачу. Соединение, очередь и задержка берутся из свойств самой задачи.
     *
     * @return string|int идентификатор записи (0 для sync)
     */
    public function dispatch(Job $job): string|int
    {
        $connection = $job->connection ?? $this->getDefaultConnection();
        $queue = $job->queue ?? $this->defaultQueue($connection);

        return $this->connection($connection)->push($this->payload($job), $queue, max(0, $job->delay));
    }

    /** Синоним dispatch() для привычного `Queue::push($job)`. */
    public function push(Job $job, ?string $queue = null, ?string $connection = null): string|int
    {
        $job->queue = $queue ?? $job->queue;
        $job->connection = $connection ?? $job->connection;

        return $this->dispatch($job);
    }

    public function later(int|DateInterval|DateTimeInterface $delay, Job $job): string|int
    {
        $job->delay = self::seconds($delay);

        return $this->dispatch($job);
    }

    /** Выполняет задачу немедленно в текущем процессе, минуя очередь. */
    public function runNow(Job $job): void
    {
        $this->container->call([$job, 'handle']);
    }

    /** Выполняет готовый payload (используется драйвером sync). */
    public function runPayload(string $payload): void
    {
        $this->runNow($this->instantiate(Payload::decode($payload)));
    }

    public function payload(Job $job): string
    {
        return Payload::make($job, $this->key());
    }

    /** @return array<string, mixed> */
    public function decode(string $payload): array
    {
        return Payload::decode($payload);
    }

    /** @param array<string, mixed> $envelope */
    public function instantiate(array $envelope): Job
    {
        return Payload::instantiate($envelope, $this->key());
    }

    /**
     * Свой тип драйвера. Фабрика получает (array $config, QueueManager $manager).
     */
    public function extend(string $driver, Closure $factory): static
    {
        $this->extensions[$driver] = $factory;
        $this->drivers = [];

        return $this;
    }

    public function failed(): FailedJobRepository
    {
        return $this->failed ??= new FailedJobRepository(
            $this->container->make(DatabaseManager::class),
            (array) ($this->config['failed'] ?? []),
        );
    }

    /** Секунды из int, DateInterval или момента времени. */
    public static function seconds(int|DateInterval|DateTimeInterface $delay): int
    {
        if ($delay instanceof DateTimeInterface) {
            return max(0, $delay->getTimestamp() - time());
        }

        if ($delay instanceof DateInterval) {
            $now = new DateTimeImmutable();

            return max(0, $now->add($delay)->getTimestamp() - $now->getTimestamp());
        }

        return max(0, $delay);
    }

    private function key(): string
    {
        return (string) ($this->config['key'] ?? '');
    }

    private function resolve(string $name): QueueDriver
    {
        $config = $this->connectionConfig($name);
        $type = (string) ($config['driver'] ?? '');

        if (isset($this->extensions[$type])) {
            return ($this->extensions[$type])($config, $this);
        }

        return match ($type) {
            'sync' => new SyncQueue(fn (string $payload) => $this->runPayload($payload)),
            'database' => new DatabaseQueue($this->container->make(DatabaseManager::class), $config),
            'broker' => new BrokerQueue($this->container->make(BrokerManager::class), $config),
            default => throw new InvalidArgumentException("Драйвер очереди [{$type}] не поддерживается (соединение [{$name}])."),
        };
    }
}
