<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Server;

use Closure;

/**
 * Присматривает за встроенными воркерами очереди: запускает N процессов `php cli serve:queue`
 * и перезапускает упавшие. Благодаря этому отдельный демон очереди не нужен:
 *
 *   BROKER_WORKERS=2  php cli serve:broker      брокер + два воркера в одной команде
 *
 * Воркеры подключаются к брокеру как обычные клиенты, поэтому тяжёлые задачи не блокируют
 * сам брокер (его цикл событий остаётся свободным для приёма сообщений).
 */
final class WorkerSupervisor
{
    private const float RESTART_DELAY = 2.0;

    /** @var array<int, array{process: resource|null, started: float, stopped: float}> */
    private array $slots = [];

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param list<string> $command Команда запуска воркера: [PHP, cli, 'serve:queue', ...].
     * @param Closure(string): void|null $log
     */
    public function __construct(
        private readonly int $count,
        private readonly array $command,
        private readonly string $cwd,
        ?Closure $log = null,
    ) {
        $this->log = $log ?? static function (string $line): void {};
    }

    public function start(): void
    {
        for ($i = 0; $i < $this->count; $i++) {
            $this->slots[$i] = ['process' => null, 'started' => 0.0, 'stopped' => 0.0];
            $this->spawn($i);
        }
    }

    /** Проверяет воркеров и перезапускает вышедших. */
    public function tick(): void
    {
        foreach ($this->slots as $i => $slot) {
            if ($slot['process'] !== null) {
                $status = proc_get_status($slot['process']);

                if ($status['running']) {
                    continue;
                }

                ($this->log)("Воркер #{$i} завершился (код {$status['exitcode']}), перезапускаю.");
                proc_close($slot['process']);
                $this->slots[$i]['process'] = null;
                $this->slots[$i]['stopped'] = microtime(true);

                continue;
            }

            if (microtime(true) - $slot['stopped'] >= self::RESTART_DELAY) {
                $this->spawn($i);
            }
        }
    }

    public function running(): int
    {
        $running = 0;

        foreach ($this->slots as $slot) {
            if ($slot['process'] !== null && proc_get_status($slot['process'])['running']) {
                $running++;
            }
        }

        return $running;
    }

    /** Мягкая остановка (SIGTERM, воркер доделывает текущую задачу), через 10 секунд принудительная. */
    public function stop(): void
    {
        foreach ($this->slots as $slot) {
            if ($slot['process'] !== null) {
                @proc_terminate($slot['process'], 15);
            }
        }

        $deadline = microtime(true) + 10.0;

        while (microtime(true) < $deadline && $this->running() > 0) {
            usleep(100_000);
        }

        foreach ($this->slots as $i => $slot) {
            if ($slot['process'] !== null) {
                if (proc_get_status($slot['process'])['running']) {
                    @proc_terminate($slot['process'], 9);
                }

                proc_close($slot['process']);
                $this->slots[$i]['process'] = null;
            }
        }
    }

    private function spawn(int $i): void
    {
        $pipes = [];
        $process = @proc_open(
            $this->command,
            [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR],
            $pipes,
            $this->cwd,
        );

        if (!is_resource($process)) {
            ($this->log)("Не удалось запустить воркер #{$i}: " . implode(' ', $this->command));
            $this->slots[$i]['stopped'] = microtime(true);

            return;
        }

        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        $this->slots[$i] = ['process' => $process, 'started' => microtime(true), 'stopped' => 0.0];
        ($this->log)("Воркер #{$i} запущен.");
    }
}
