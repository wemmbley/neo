<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Queue\QueueManager;
use Neo\Foundation\Queue\Worker;
use Neo\Foundation\Queue\WorkerOptions;
use Throwable;

/**
 * Демон очереди: выполняет задачи из БД (или брокера) в бесконечном цикле.
 *
 *   php cli serve:queue                              соединение QUEUE_CONNECTION, очередь default
 *   php cli serve:queue --queue=critical,default     критичная очередь опрашивается первой
 *   php cli serve:queue --connection=broker
 *   php cli serve:queue --once                       одна задача и выход (удобно в cron/тестах)
 *   php cli serve:queue --stop-when-empty            разобрать накопившееся и выйти
 *   php cli serve:queue --max-time=3600 --memory=128 перезапуск демона раз в час или при росте памяти
 *
 * Останавливается по Ctrl+C / SIGTERM после завершения текущей задачи.
 * В продакшене держите под supervisor или systemd (см. docs/Specifications/Queue Specification.md):
 * код грузится один раз, поэтому после деплоя демон нужно перезапустить.
 */
class ServeQueueCommand extends Command
{
    protected string $signature = 'serve:queue {--connection= : Соединение очереди (по умолчанию QUEUE_CONNECTION)} {--queue= : Очереди через запятую, по убыванию приоритета} {--sleep=3 : Пауза при пустой очереди, секунды} {--tries=0 : Число попыток для всех задач (0 = как в задаче)} {--max-jobs=0 : Выйти после N задач} {--max-time=0 : Выйти через N секунд} {--memory=128 : Выйти, если процесс занял больше N МБ} {--once : Выполнить одну задачу и выйти} {--stop-when-empty : Выйти, когда очередь опустела}';

    protected string $description = 'Запускает демон очереди: выполняет задачи (БД или брокер)';

    public function __construct(
        private readonly QueueManager $queues,
        private readonly ServiceContainer $container,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $connection = (string) ($this->option('connection') ?: $this->queues->getDefaultConnection());

        try {
            $config = $this->queues->connectionConfig($connection);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (($config['driver'] ?? '') === 'sync') {
            $this->error("Соединение [{$connection}] использует драйвер sync: задачи выполняются сразу, демон не нужен. Выберите database или broker (QUEUE_CONNECTION).");

            return self::FAILURE;
        }

        $queueList = (string) ($this->option('queue') ?: ($config['queue'] ?? 'default'));
        $names = array_values(array_filter(array_map('trim', explode(',', $queueList)), static fn (string $q): bool => $q !== ''));

        $options = new WorkerOptions(
            sleep: max(1, (int) $this->option('sleep')),
            tries: max(0, (int) $this->option('tries')),
            maxJobs: max(0, (int) $this->option('max-jobs')),
            maxTime: max(0, (int) $this->option('max-time')),
            memory: max(0, (int) $this->option('memory')),
            stopWhenEmpty: (bool) $this->option('stop-when-empty'),
            once: (bool) $this->option('once'),
        );

        $events = $this->container->has(Dispatcher::class) ? $this->container->make(Dispatcher::class) : null;
        $worker = new Worker($this->queues, $this->container, $events);

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, static fn () => $worker->stop(), false);
            pcntl_signal(SIGTERM, static fn () => $worker->stop(), false);
        }

        $this->info('Neo Queue: соединение [' . $connection . '] (' . ($config['driver'] ?? '?') . '), очереди: ' . implode(', ', $names) . '  (Ctrl+C для остановки)');

        $code = $worker->daemon($connection, $names, $options, function (string $line): void {
            $this->line('[' . date('H:i:s') . '] ' . $line);
        });

        $this->line('Остановлен. Выполнено задач: ' . $worker->processed() . '.');

        return $code;
    }
}
