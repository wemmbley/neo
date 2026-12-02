<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Closure;
use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Queue\Drivers\QueueDriver;
use Neo\Foundation\Queue\Exceptions\JobTimeoutException;
use Neo\Foundation\Queue\Exceptions\MaxAttemptsExceededException;
use Neo\Information\Logger\Managers\LogManager;
use Neo\Information\Persistence\Database\DatabaseManager;
use Throwable;

/**
 * Воркер очереди: берёт задачи из драйвера и выполняет их.
 *
 * Жизненный цикл задачи:
 *   pop → handle() → ack                                   успех
 *   pop → исключение, попытки остались → release(backoff)  повтор
 *   pop → исключение, попыток нет → failed_jobs + ack      провал (+ Job::failed(), Log::report())
 *
 * События Dispatcher: queue.job.processing, queue.job.processed, queue.job.failed.
 */
final class Worker
{
    private bool $stop = false;

    private int $processed = 0;

    public function __construct(
        private readonly QueueManager $queues,
        private readonly ServiceContainer $container,
        private readonly ?Dispatcher $events = null,
    ) {}

    /** Просит демон завершиться после текущей задачи (вызывается из обработчика SIGTERM). */
    public function stop(): void
    {
        $this->stop = true;
    }

    public function processed(): int
    {
        return $this->processed;
    }

    /**
     * Основной цикл. Возвращает код выхода процесса.
     *
     * @param list<string>       $queues
     * @param Closure(string): void|null $log
     */
    public function daemon(string $connection, array $queues, WorkerOptions $options, ?Closure $log = null): int
    {
        $log ??= static function (string $line): void {};
        $driver = $this->queues->connection($connection);
        $driver->daemon();

        $startedAt = time();
        $wait = $driver->waits() ? max(1, $options->sleep) : 0;

        while (!$this->stop) {
            if ($options->maxTime > 0 && time() - $startedAt >= $options->maxTime) {
                $log('Лимит времени работы (--max-time) достигнут, выхожу.');
                break;
            }

            if ($options->maxJobs > 0 && $this->processed >= $options->maxJobs) {
                $log('Лимит задач (--max-jobs) достигнут, выхожу.');
                break;
            }

            if ($options->memory > 0 && memory_get_usage(true) / 1048576 >= $options->memory) {
                $log("Память процесса превысила {$options->memory} МБ, выхожу (процесс-менеджер перезапустит демон).");
                break;
            }

            try {
                $reserved = $driver->pop($queues, $wait);
            } catch (Throwable $e) {
                $log('✖ Очередь недоступна: ' . $e->getMessage());
                $this->recoverDatabase();
                $this->pause(max(1, $options->sleep));

                continue;
            }

            if ($reserved === null) {
                if ($options->stopWhenEmpty) {
                    break;
                }

                if (!$driver->waits()) {
                    $this->pause($options->sleep);
                }

                continue;
            }

            $this->process($driver, $connection, $reserved, $options, $log);
            $this->processed++;

            if ($options->once) {
                break;
            }
        }

        return 0;
    }

    /**
     * Выполняет одну выданную задачу: успех, повтор или провал.
     *
     * @param Closure(string): void|null $log
     */
    public function process(QueueDriver $driver, string $connection, ReservedJob $reserved, WorkerOptions $options, ?Closure $log = null): void
    {
        $log ??= static function (string $line): void {};
        $started = microtime(true);
        $name = '(неизвестная задача)';
        $job = null;

        try {
            $envelope = $this->queues->decode($reserved->payload);
            $name = (string) ($envelope['job'] ?? $name);
            $job = $this->queues->instantiate($envelope);
        } catch (Throwable $e) {
            # Задачу невозможно ни восстановить, ни выполнить: повторять бессмысленно.
            $this->fail($driver, $connection, $reserved, null, $name, $e, $log);

            return;
        }

        $maxTries = $options->tries > 0 ? $options->tries : max(1, (int) ($envelope['tries'] ?? 1));

        # Воркер умирал посреди задачи (attempts растёт при выдаче) и лимит уже выбран: не запускаем снова.
        if ($reserved->attempts > $maxTries) {
            $this->fail($driver, $connection, $reserved, $job, $name, new MaxAttemptsExceededException("Задача {$name} превысила число попыток ({$maxTries})."), $log);

            return;
        }

        $this->events?->dispatch('queue.job.processing', [$name, $reserved]);

        try {
            $this->run($job, (int) ($envelope['timeout'] ?? 0));
            $driver->ack($reserved);

            $log(sprintf('✔ %s  #%s  %d мс', $name, (string) $reserved->id, (int) ((microtime(true) - $started) * 1000)));
            $this->events?->dispatch('queue.job.processed', [$name, $reserved]);
        } catch (Throwable $e) {
            if ($reserved->attempts >= $maxTries) {
                $this->fail($driver, $connection, $reserved, $job, $name, $e, $log);

                return;
            }

            $delay = $this->backoff($envelope['backoff'] ?? 0, $reserved->attempts);
            $driver->release($reserved, $delay);

            $log(sprintf('↻ %s  попытка %d/%d не удалась, повтор через %d с: %s', $name, $reserved->attempts, $maxTries, $delay, $e->getMessage()));
        }
    }

    private function run(Job $job, int $timeout): void
    {
        $armed = $timeout > 0 && function_exists('pcntl_alarm') && function_exists('pcntl_async_signals');

        if ($armed) {
            pcntl_async_signals(true);
            pcntl_signal(SIGALRM, static function () use ($timeout): void {
                throw new JobTimeoutException("Задача не уложилась в {$timeout} с.");
            });
            pcntl_alarm($timeout);
        }

        try {
            $this->container->call([$job, 'handle']);
        } finally {
            if ($armed) {
                pcntl_alarm(0);
                pcntl_signal(SIGALRM, SIG_DFL);
            }
        }
    }

    /**
     * @param Closure(string): void $log
     */
    private function fail(QueueDriver $driver, string $connection, ReservedJob $reserved, ?Job $job, string $name, Throwable $e, Closure $log): void
    {
        try {
            $this->queues->failed()->log($connection, $reserved->queue, $reserved->payload, $e);
        } catch (Throwable $storage) {
            # Не смогли записать в failed_jobs: задачу НЕ удаляем, вернём чуть позже, чтобы её не потерять.
            $driver->release($reserved, 60);
            $log('✖ ' . $name . ': не удалось сохранить в failed_jobs (' . $storage->getMessage() . '), вернул в очередь на 60 с.');

            return;
        }

        $driver->ack($reserved);

        if ($job !== null) {
            try {
                $job->failed($e);
            } catch (Throwable) {
                // Ошибка в хуке failed() не должна ломать воркер.
            }
        }

        try {
            $this->container->make(LogManager::class)->report($e);
        } catch (Throwable) {
            // Репортёр (файл, Telegram) недоступен: задача уже в failed_jobs.
        }

        $this->events?->dispatch('queue.job.failed', [$name, $e]);
        $log('✖ ' . $name . ' провалена: ' . $e->getMessage());
    }

    private function backoff(mixed $backoff, int $attempt): int
    {
        if (is_array($backoff)) {
            if ($backoff === []) {
                return 0;
            }

            $list = array_values($backoff);

            return max(0, (int) ($list[min($attempt, count($list)) - 1] ?? end($list)));
        }

        return max(0, (int) $backoff);
    }

    /** Сон короткими шагами, чтобы SIGTERM срабатывал сразу. */
    private function pause(int $seconds): void
    {
        $until = microtime(true) + max(0, $seconds);

        while (!$this->stop && microtime(true) < $until) {
            usleep(100_000);
        }
    }

    /** После обрыва связи с MySQL следующее обращение откроет новое соединение. */
    private function recoverDatabase(): void
    {
        try {
            if ($this->container->has(DatabaseManager::class)) {
                $this->container->make(DatabaseManager::class)->purge();
            }
        } catch (Throwable) {
            // Нечего восстанавливать.
        }
    }
}
