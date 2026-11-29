<?php

declare(strict_types=1);

namespace Neo\Foundation\Runtime\Loop;

use Closure;

/**
 * Минимальный цикл событий на stream_select(): работает везде, где есть PHP (Linux, Windows, без расширений).
 *
 * Нужен процессам, которым надо ждать сразу несколько вещей в одном потоке исполнения: HTTP-серверу
 * на сокетах (`php cli serve`) и демону мониторинга (UDP-приём + SSE-клиенты + таймеры). Это не замена
 * корутинам Swoole: обработчик, который работает долго, блокирует весь цикл.
 *
 *   $loop->onReadable($socket, fn ($s) => ...);
 *   $loop->onWritable($socket, fn ($s) => ...);   // снимается offWritable(), когда писать больше нечего
 *   $loop->every(1.0, fn () => ...);              // периодический таймер
 *   $loop->after(5.0, fn () => ...);              // разовый таймер
 *   $loop->run();                                  // блокирует до stop()
 */
final class StreamLoop
{
    /** @var array<int, resource> */
    private array $readStreams = [];

    /** @var array<int, Closure> */
    private array $readHandlers = [];

    /** @var array<int, resource> */
    private array $writeStreams = [];

    /** @var array<int, Closure> */
    private array $writeHandlers = [];

    /** @var array<int, array{at: float, every: float, callback: Closure}> */
    private array $timers = [];

    private int $nextTimer = 1;

    private bool $running = false;

    /** Максимальная пауза select(), секунды: через неё цикл проверяет сигналы и флаг остановки. */
    private float $maxWait = 0.5;

    /** @param resource $stream */
    public function onReadable($stream, Closure $handler): void
    {
        $id = (int) $stream;
        $this->readStreams[$id] = $stream;
        $this->readHandlers[$id] = $handler;
    }

    /** @param resource $stream */
    public function offReadable($stream): void
    {
        $id = (int) $stream;
        unset($this->readStreams[$id], $this->readHandlers[$id]);
    }

    /** @param resource $stream */
    public function onWritable($stream, Closure $handler): void
    {
        $id = (int) $stream;
        $this->writeStreams[$id] = $stream;
        $this->writeHandlers[$id] = $handler;
    }

    /** @param resource $stream */
    public function offWritable($stream): void
    {
        $id = (int) $stream;
        unset($this->writeStreams[$id], $this->writeHandlers[$id]);
    }

    /** Снимает все наблюдатели потока (перед fclose()). @param resource $stream */
    public function forget($stream): void
    {
        $this->offReadable($stream);
        $this->offWritable($stream);
    }

    /** @return int идентификатор таймера для {@see cancel()} */
    public function every(float $seconds, Closure $callback): int
    {
        $seconds = max(0.001, $seconds);
        $id = $this->nextTimer++;
        $this->timers[$id] = ['at' => microtime(true) + $seconds, 'every' => $seconds, 'callback' => $callback];

        return $id;
    }

    public function after(float $seconds, Closure $callback): int
    {
        $id = $this->nextTimer++;
        $this->timers[$id] = ['at' => microtime(true) + max(0.0, $seconds), 'every' => 0.0, 'callback' => $callback];

        return $id;
    }

    public function cancel(int $timerId): void
    {
        unset($this->timers[$timerId]);
    }

    public function stop(): void
    {
        $this->running = false;
    }

    public function isRunning(): bool
    {
        return $this->running;
    }

    public function run(): void
    {
        $this->running = true;

        while ($this->running) {
            $this->tick();
        }
    }

    /** Один проход: ждёт готовности потоков не дольше ближайшего таймера, затем вызывает обработчики. */
    public function tick(): void
    {
        $wait = $this->maxWait;
        $now = microtime(true);

        foreach ($this->timers as $timer) {
            $wait = min($wait, max(0.0, $timer['at'] - $now));
        }

        $read = $this->readStreams;
        $write = $this->writeStreams;
        $except = null;

        if ($read === [] && $write === []) {
            # select() без потоков на Windows возвращает ошибку сразу; просто спим до таймера.
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        } else {
            $seconds = (int) $wait;
            $micro = (int) (($wait - $seconds) * 1_000_000);

            # Сигнал (SIGTERM/SIGINT) прерывает select(): это не ошибка, просто идём на новый круг.
            $ready = @stream_select($read, $write, $except, $seconds, $micro);

            if ($ready !== false && $ready > 0) {
                foreach ($read as $stream) {
                    $handler = $this->readHandlers[(int) $stream] ?? null;

                    if ($handler !== null) {
                        $handler($stream);
                    }
                }

                foreach ($write as $stream) {
                    $handler = $this->writeHandlers[(int) $stream] ?? null;

                    if ($handler !== null) {
                        $handler($stream);
                    }
                }
            }
        }

        $this->fireTimers();

        if (function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }
    }

    private function fireTimers(): void
    {
        if ($this->timers === []) {
            return;
        }

        $now = microtime(true);

        foreach ($this->timers as $id => $timer) {
            if (!isset($this->timers[$id]) || $timer['at'] > $now) {
                continue;
            }

            if ($timer['every'] > 0) {
                # Следующий срабатывает не раньше, чем через период после текущего момента: пропущенные тики не копятся.
                $this->timers[$id]['at'] = $now + $timer['every'];
            } else {
                unset($this->timers[$id]);
            }

            ($timer['callback'])();
        }
    }
}
