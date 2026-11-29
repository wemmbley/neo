<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

use Closure;

/**
 * Несколько процессов-воркеров для sync-сервера (pcntl_fork, только Linux/macOS).
 *
 * Слушающий сокет создаёт родитель, воркеры наследуют его и делят очередь соединений. Родитель только
 * следит: упавший воркер (например, из-за exit() в коде приложения) заменяется новым. Ctrl+C и SIGTERM
 * останавливают всех. Если воркеры падают сразу при старте, пул сдаётся, а не крутится бесконечно.
 */
final class WorkerPool
{
    private bool $stopping = false;

    /** @var array<int, true> pid воркеров */
    private array $children = [];

    public function __construct(private readonly int $count) {}

    public static function supported(): bool
    {
        return function_exists('pcntl_fork') && function_exists('pcntl_async_signals') && PHP_OS_FAMILY !== 'Windows';
    }

    /**
     * @param Closure(): void $worker выполняется в дочернем процессе до остановки
     * @return int код выхода
     */
    public function run(Closure $worker): int
    {
        pcntl_async_signals(true);

        $stop = function (): void {
            $this->stopping = true;

            foreach (array_keys($this->children) as $pid) {
                posix_kill($pid, SIGTERM);
            }
        };

        # restart_syscalls=false: иначе waitpid() внутри pcntl_wait() перезапускается после сигнала и обработчик PHP не успевает выполниться.
        pcntl_signal(SIGINT, $stop, false);
        pcntl_signal(SIGTERM, $stop, false);

        $quickDeaths = 0;
        $startedAt = [];

        for ($i = 0; $i < $this->count; $i++) {
            $this->spawn($worker, $startedAt);
        }

        while ($this->children !== []) {
            $pid = pcntl_wait($status);

            if ($pid <= 0) {
                if ($pid === -1 && pcntl_get_last_error() === PCNTL_ECHILD) {
                    break;
                }

                continue;
            }

            unset($this->children[$pid]);
            $lived = microtime(true) - ($startedAt[$pid] ?? 0);
            unset($startedAt[$pid]);

            if ($this->stopping) {
                continue;
            }

            $quickDeaths = $lived < 1.0 ? $quickDeaths + 1 : 0;

            if ($quickDeaths >= 5) {
                $this->stopping = true;
                $stop();
                fwrite(STDERR, "Воркеры падают сразу после старта, остановка.\n");

                return 1;
            }

            $this->spawn($worker, $startedAt);
        }

        return 0;
    }

    /** @param array<int, float> $startedAt */
    private function spawn(Closure $worker, array &$startedAt): void
    {
        $pid = pcntl_fork();

        if ($pid === -1) {
            fwrite(STDERR, "Не удалось создать воркер (fork).\n");

            return;
        }

        if ($pid === 0) {
            # Дочерний процесс: родительские обработчики сигналов ему не нужны.
            $this->children = [];
            pcntl_signal(SIGINT, SIG_DFL);
            pcntl_signal(SIGTERM, SIG_DFL);
            $worker();

            exit(0);
        }

        $this->children[$pid] = true;
        $startedAt[$pid] = microtime(true);
    }
}
