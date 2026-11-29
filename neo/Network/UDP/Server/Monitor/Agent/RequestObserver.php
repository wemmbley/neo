<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Agent;

use Closure;
use Neo\Foundation\Runtime\Context;
use Neo\Foundation\Runtime\RuntimeContract;
use Neo\Network\Http\Contracts\RequestObserverContract;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Neo\Network\UDP\Server\Monitor\Wire\Wire;
use Throwable;

/**
 * Собирает метрики запросов в приложении и отправляет их демону мониторинга.
 *
 * Два режима, один формат данных на выходе:
 *   sync (FPM, `php cli serve`)  на каждый запрос уходит один UDP-пакет REQ после ответа клиенту;
 *   aggregate (Swoole)           воркер копит агрегаты в обычных PHP-массивах (корутины не прерываются
 *                                посреди инкремента, блокировки не нужны) и раз в секунду шлёт BATCH.
 *
 * Горячий путь: два-три hrtime(), инкременты и один pack(). Любая ошибка внутри наблюдателя глотается:
 * мониторинг не имеет права уронить запрос.
 */
final class RequestObserver implements RequestObserverContract
{
    public const string KEY = 'neo.monitor.request';

    private const int MAX_ROUTES = 300;

    private const int SEEN_TTL = 60;

    private bool $aggregate = false;

    /** true: процесс обрабатывает по одному запросу (sync-сервер), поэтому CPU запроса можно мерить через getrusage(). */
    private bool $exclusive = false;

    /** @var Closure(int): void|null */
    private ?Closure $cancelTick = null;

    /** @var array<string, array<string, mixed>> */
    private array $routes = [];

    /** @var array<int, array{0: int, 1: int, 2: int, 3: string|null}> */
    private array $queries = [];

    /** @var array<int, int> хеш SQL => время, когда текст запроса последний раз отправляли демону */
    private array $seen = [];

    private int $windowStart = 0;

    private int $lastLagTick = 0;

    private int $lagMaxUs = 0;

    private int $flushTimer = 0;

    private int $lagTimer = 0;

    /** @var Closure(): array{coroutines?: int, pool?: array{0: int, 1: int, 2: int, 3: int, 4: int}}|null */
    private ?Closure $gauges = null;

    private readonly int $pid;

    public function __construct(
        private readonly UdpSender $sender,
        private readonly int $slowUs = 300_000,
        private readonly bool $measureCpu = true,
    ) {
        $this->pid = getmypid() ?: 0;
    }

    public function begin(): object
    {
        $stat = new RequestStat(hrtime(true));

        if ($this->measureCpu && (!$this->aggregate || $this->exclusive)) {
            $stat->cpu0 = getrusage() ?: null;
        }

        Context::set(self::KEY, $stat);

        return $stat;
    }

    public function emitted(object $token): void
    {
        $token->emitNs = hrtime(true);
    }

    public function finished(object $token, Request $request, ?Response $response): void
    {
        try {
            Context::destroy(self::KEY);

            $end = hrtime(true);
            $emit = $token->emitNs !== 0 ? $token->emitNs : $end;
            $latency = intdiv($emit - $token->startNs, 1000);
            $busy = intdiv($end - $token->startNs, 1000);
            $status = $response?->status() ?? 0;
            $route = $this->routeName($request);
            $cpu = 0;

            if ($token->cpu0 !== null && ($now = getrusage()) !== false) {
                $cpu = ($now['ru_utime.tv_sec'] - $token->cpu0['ru_utime.tv_sec']) * 1_000_000
                    + ($now['ru_utime.tv_usec'] - $token->cpu0['ru_utime.tv_usec'])
                    + ($now['ru_stime.tv_sec'] - $token->cpu0['ru_stime.tv_sec']) * 1_000_000
                    + ($now['ru_stime.tv_usec'] - $token->cpu0['ru_stime.tv_usec']);
            }

            $slow = $latency >= $this->slowUs;
            $flags = ($slow ? Wire::FLAG_SLOW : 0) | ($response === null ? Wire::FLAG_ABORTED : 0);

            if ($this->aggregate) {
                $this->record($route, $status, $latency, $busy, $cpu, $token);

                if ($slow) {
                    $this->sender->send($this->encodeRequest(Wire::TYPE_SLOW, $status, $flags, $latency, $busy, $cpu, $route, $token));
                }

                return;
            }

            $this->sender->send($this->encodeRequest(Wire::TYPE_REQ, $status, $flags, $latency, $busy, $cpu, $route, $token));
        } catch (Throwable) {
            # Мониторинг не должен влиять на запрос.
        }
    }

    // ------------------------------------------------------------------
    // Подключение к приложению
    // ------------------------------------------------------------------

    /** Слушатель SQL для DatabaseManager::listen(). */
    public function onQuery(string $sql, array $bindings, float $ms): void
    {
        $stat = Context::get(self::KEY);

        if ($stat instanceof RequestStat) {
            $stat->query($sql, $ms);
        }
    }

    /** Наблюдатель ожидания пула для DatabaseManager::observePoolWait(), секунды. */
    public function onPoolWait(float $seconds): void
    {
        $stat = Context::get(self::KEY);

        if ($stat instanceof RequestStat) {
            $stat->poolWait($seconds);
        }
    }

    /** Фаза из кода приложения (рендер шаблона, исходящий HTTP): `$observer->phase('view', $ms)`. */
    public function phase(string $name, float $ms): void
    {
        $stat = Context::get(self::KEY);

        if ($stat instanceof RequestStat) {
            $stat->phase($name, $ms);
        }
    }

    /**
     * Режим воркера Swoole: агрегаты раз в секунду и замер лага цикла событий каждые 100 мс.
     *
     * @param Closure(): array{coroutines?: int, pool?: array{0: int, 1: int, 2: int, 3: int, 4: int}}|null $gauges
     */
    public function startAggregation(RuntimeContract $runtime, ?Closure $gauges = null): void
    {
        $this->startAggregationOn(
            static fn (float $seconds, Closure $callback): int => $runtime->tick($seconds, $callback),
            static function (int $id) use ($runtime): void {
                $runtime->clearTick($id);
            },
            $gauges,
            false,
        );
    }

    /**
     * Агрегация на произвольных таймерах: так работает sync-сервер (`php cli serve`) на своём StreamLoop,
     * чтобы слать демону один пакет в секунду вместо пакета на запрос.
     *
     * @param Closure(float, Closure): int $every
     * @param Closure(int): void $cancel
     * @param Closure(): array{coroutines?: int, pool?: array{0: int, 1: int, 2: int, 3: int, 4: int}}|null $gauges
     * @param bool $exclusive процесс обрабатывает по одному запросу: меряем CPU через getrusage(), лаг цикла не нужен
     */
    public function startAggregationOn(Closure $every, Closure $cancel, ?Closure $gauges = null, bool $exclusive = false): void
    {
        $this->aggregate = true;
        $this->exclusive = $exclusive;
        $this->gauges = $gauges;
        $this->cancelTick = $cancel;
        $this->windowStart = hrtime(true);
        $this->lastLagTick = $this->windowStart;
        $this->flushTimer = $every(1.0, fn () => $this->flush());
        $this->lagTimer = $exclusive ? 0 : $every(0.1, fn () => $this->lagTick());
    }

    public function stopAggregation(?RuntimeContract $runtime = null): void
    {
        if (!$this->aggregate) {
            return;
        }

        $this->flush();
        $this->aggregate = false;

        foreach ([$this->flushTimer, $this->lagTimer] as $timer) {
            if ($timer > 0 && $this->cancelTick !== null) {
                try {
                    ($this->cancelTick)($timer);
                } catch (Throwable) {
                    # Таймер уже снят вместе с циклом событий.
                }
            }
        }

        $this->flushTimer = $this->lagTimer = 0;
        $this->cancelTick = null;
    }

    public function isAggregating(): bool
    {
        return $this->aggregate;
    }

    /** Отправляет накопленное демону (раз в секунду из таймера). */
    public function flush(): void
    {
        try {
            $now = hrtime(true);
            $windowMs = intdiv($now - $this->windowStart, 1_000_000);
            $this->windowStart = $now;

            $gauges = $this->gauges !== null ? ($this->gauges)() : [];

            $queries = [];

            foreach ($this->queries as $hash => [$count, $us, $max, $text]) {
                $queries[$hash] = [$count, $us, $max, $this->textFor($hash, $text)];
            }

            $packets = Wire::encodeBatch(
                $this->pid,
                $windowMs,
                [
                    'lag_us' => $this->lagMaxUs,
                    'coroutines' => (int) ($gauges['coroutines'] ?? 0),
                    'mem' => memory_get_usage(true),
                    'kind' => $this->exclusive ? 1 : 0,
                    'pool' => $gauges['pool'] ?? [0, 0, 0, 0, 0],
                ],
                $this->routes,
                $queries,
            );

            $this->routes = [];
            $this->queries = [];
            $this->lagMaxUs = 0;

            foreach ($packets as $packet) {
                $this->sender->send($packet);
            }
        } catch (Throwable) {
            $this->routes = [];
            $this->queries = [];
        }
    }

    private function lagTick(): void
    {
        $now = hrtime(true);
        $late = intdiv($now - $this->lastLagTick, 1000) - 100_000;
        $this->lastLagTick = $now;

        if ($late > $this->lagMaxUs) {
            $this->lagMaxUs = $late;
        }
    }

    // ------------------------------------------------------------------

    private function routeName(Request $request): string
    {
        $route = $request->route();

        if ($route === null) {
            return '(no route)';
        }

        return $request->method() . ' /' . ltrim($route->uri(), '/');
    }

    private function encodeRequest(int $type, int $status, int $flags, int $latency, int $busy, int $cpu, string $route, RequestStat $stat): string
    {
        $queries = [];

        foreach ($stat->queries as $hash => [$count, $us, $max, $sql]) {
            $queries[$hash] = [$count, $us, $max, $this->textFor($hash, $sql)];
        }

        return Wire::encodeRequest(
            $type, $this->pid, $status, $flags, $stat->dbCount, $latency, $busy,
            $stat->dbUs, $stat->poolUs, $stat->viewUs, $stat->httpUs, $cpu, $route, $queries,
        );
    }

    /** Текст SQL отправляется, только если демон давно (или ни разу) его не получал: иначе хватает хеша. */
    private function textFor(int $hash, ?string $sql): ?string
    {
        if ($sql === null) {
            return null;
        }

        $now = time();

        if (isset($this->seen[$hash]) && $now - $this->seen[$hash] < self::SEEN_TTL) {
            return null;
        }

        if (count($this->seen) > 2048) {
            $this->seen = [];
        }

        $this->seen[$hash] = $now;

        return $sql;
    }

    private function record(string $route, int $status, int $latency, int $busy, int $cpu, RequestStat $stat): void
    {
        if (!isset($this->routes[$route])) {
            if (count($this->routes) >= self::MAX_ROUTES) {
                $route = '(other)';
            }

            $this->routes[$route] ??= [
                'count' => 0, 's2' => 0, 's3' => 0, 's4' => 0, 's5' => 0,
                'lat' => 0, 'lat_max' => 0, 'busy' => 0,
                'db_n' => 0, 'db' => 0, 'pool' => 0, 'view' => 0, 'http' => 0, 'cpu' => 0,
                'hist' => array_fill(0, Wire::BUCKETS, 0),
            ];
        }

        $r = &$this->routes[$route];
        $r['count']++;

        match (intdiv($status, 100)) {
            2 => $r['s2']++,
            3 => $r['s3']++,
            4 => $r['s4']++,
            default => $r['s5']++,
        };

        $r['lat'] += $latency;
        $r['busy'] += $busy;

        if ($latency > $r['lat_max']) {
            $r['lat_max'] = $latency;
        }

        $r['db_n'] += $stat->dbCount;
        $r['db'] += $stat->dbUs;
        $r['pool'] += $stat->poolUs;
        $r['view'] += $stat->viewUs;
        $r['http'] += $stat->httpUs;
        $r['cpu'] += $cpu;
        $r['hist'][Wire::bucket($latency)]++;

        foreach ($stat->queries as $hash => [$count, $us, $max, $sql]) {
            if (isset($this->queries[$hash])) {
                $q = &$this->queries[$hash];
                $q[0] += $count;
                $q[1] += $us;
                $q[2] = max($q[2], $max);
                unset($q);
            } elseif (count($this->queries) < 64) {
                $this->queries[$hash] = [$count, $us, $max, $sql];
            }
        }
    }
}
