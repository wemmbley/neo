<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

use Closure;
use DateTimeImmutable;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Queue\Job;
use Neo\Foundation\Queue\QueueManager;
use Neo\Information\Logger\Managers\LogManager;
use RuntimeException;
use Throwable;

/**
 * Выполняет задания, которые должны сработать в данную минуту.
 *
 * Консольные команды и exec запускаются дочерними процессами (изоляция: падение или утечка памяти
 * задания не задевает остальные); runInBackground() запускает их параллельно, прогон дожидается всех.
 * call() выполняется в этом процессе, job() отправляется в очередь.
 */
final class ScheduleRunner
{
    public function __construct(
        private readonly Schedule $schedule,
        private readonly ServiceContainer $container,
        private readonly Mutex $mutex,
    ) {}

    /**
     * @param Closure(string): void|null $log
     *
     * @return int сколько заданий выполнено
     */
    public function run(DateTimeImmutable $now, ?Closure $log = null): int
    {
        $log ??= static function (string $line): void {};
        $environment = (string) config('app.env', 'production');
        $timezone = (string) config('schedule.timezone', date_default_timezone_get());

        $due = $this->schedule->dueEvents($now, $environment, $timezone);
        $running = [];
        $executed = 0;

        foreach ($due as $event) {
            if ($event->withoutOverlapping && !$this->mutex->acquire($event)) {
                $log('⏭  ' . $event->description() . ': предыдущий запуск ещё не завершён, пропускаю.');

                continue;
            }

            $executed++;

            foreach ($event->before as $hook) {
                $this->safely($hook);
            }

            try {
                if (in_array($event->type, [Event::COMMAND, Event::EXEC], true)) {
                    $process = $this->start($event);

                    if ($event->background) {
                        $running[] = [$event, $process, microtime(true)];

                        continue;
                    }

                    $this->finish($event, $process, microtime(true), $log);

                    continue;
                }

                $started = microtime(true);
                $this->runInProcess($event);
                $this->completed($event, null, $started, $log);
            } catch (Throwable $e) {
                $this->failed($event, $e, $log);
            }
        }

        foreach ($running as [$event, $process, $started]) {
            $this->finish($event, $process, $started, $log);
        }

        return $executed;
    }

    /** @return array{0: resource, 1: array<int, resource>} */
    private function start(Event $event): array
    {
        $out = $event->outputPath !== null
            ? ['file', $event->outputPath, $event->outputAppend ? 'a' : 'w']
            : ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'w'];

        $descriptors = [0 => ['pipe', 'r'], 1 => $out, 2 => $out];
        $pipes = [];

        $command = $event->type === Event::COMMAND
            ? [PHP_BINARY, base_path('cli'), ...$this->tokenize((string) $event->subject)]
            : (string) $event->subject;

        $process = @proc_open($command, $descriptors, $pipes, base_path());

        if (!is_resource($process)) {
            throw new RuntimeException('Не удалось запустить процесс: ' . $event->description());
        }

        isset($pipes[0]) && is_resource($pipes[0]) && fclose($pipes[0]);

        return [$process, $pipes];
    }

    /**
     * @param array{0: resource, 1: array<int, resource>} $process
     * @param Closure(string): void                        $log
     */
    private function finish(Event $event, array $process, float $started, Closure $log): void
    {
        $code = proc_close($process[0]);

        if ($code === 0) {
            $this->completed($event, null, $started, $log);

            return;
        }

        $this->failed($event, new RuntimeException("Задание «{$event->description()}» завершилось с кодом {$code}."), $log);
    }

    private function runInProcess(Event $event): void
    {
        if ($event->type === Event::CALLBACK) {
            $this->container->call($event->subject, (array) ($event->options['parameters'] ?? []));

            return;
        }

        $job = $event->subject;

        if (is_string($job)) {
            $job = $this->container->make($job);
        }

        if (!$job instanceof Job) {
            throw new RuntimeException('schedule->job() ожидает объект или класс, наследующий ' . Job::class . '.');
        }

        $job->queue = $event->options['queue'] ?? $job->queue;
        $job->connection = $event->options['connection'] ?? $job->connection;
        $this->container->make(QueueManager::class)->dispatch($job);
    }

    /** @param Closure(string): void $log */
    private function completed(Event $event, ?Throwable $e, float $started, Closure $log): void
    {
        $this->release($event);
        $log(sprintf('✔ %s  %d мс', $event->description(), (int) ((microtime(true) - $started) * 1000)));

        foreach ([...$event->onSuccess, ...$event->after] as $hook) {
            $this->safely($hook);
        }
    }

    /** @param Closure(string): void $log */
    private function failed(Event $event, Throwable $e, Closure $log): void
    {
        $this->release($event);
        $log('✖ ' . $event->description() . ': ' . $e->getMessage());

        foreach ([...$event->onFailure, ...$event->after] as $hook) {
            $this->safely($hook, $e);
        }

        try {
            $this->container->make(LogManager::class)->report($e); // файл, Telegram и другие каналы репортинга
        } catch (Throwable) {
            // репортёр недоступен
        }
    }

    private function release(Event $event): void
    {
        $event->withoutOverlapping && $this->mutex->release($event);
    }

    /** Ошибка в пользовательском хуке не должна ломать остальные задания. */
    private function safely(Closure $hook, ?Throwable $e = null): void
    {
        try {
            $hook($e);
        } catch (Throwable) {
        }
    }

    /**
     * Разбивает строку команды на аргументы с учётом кавычек: `mail:send "Привет, мир" --x=1`.
     *
     * @return list<string>
     */
    private function tokenize(string $line): array
    {
        preg_match_all('/"((?:\\\\.|[^"\\\\])*)"|\'([^\']*)\'|(\S+)/u', $line, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $m): string => ($m[3] ?? '') !== '' ? $m[3] : (($m[2] ?? '') !== '' ? $m[2] : stripcslashes($m[1] ?? '')), $matches);
    }
}
