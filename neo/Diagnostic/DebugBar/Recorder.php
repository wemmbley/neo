<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar;

/**
 * Всё, что дебагбар собрал за ОДИН запрос. Живёт в Context запроса (корутина Swoole = свой Recorder),
 * поэтому одновременные запросы не смешиваются. Только копит сырые данные: оформлением занимается {@see Collector}.
 */
final class Recorder
{
    public bool $paused = false;

    /** @var list<array<string, mixed>> */
    public array $messages = [];

    /** @var list<array<string, mixed>> */
    public array $queries = [];

    public int $queriesDropped = 0;

    /** @var list<array<string, mixed>> события БД: транзакции */
    public array $dbEvents = [];

    /**
     * Плоский список узлов дерева View. Узел: k (вид), n (имя), f (файл), p (родитель), s (старт, мс от начала запроса),
     * d (длительность, мс), cm (компиляция, мс), v (переменные), x (пометка: hit/miss).
     *
     * @var list<array<string, mixed>>
     */
    public array $nodes = [];

    /** @var list<int> стек открытых узлов */
    public array $nodeStack = [];

    public int $nodesDropped = 0;

    public ?string $pendingKind = null;

    /** @var list<array<string, mixed>> */
    public array $mails = [];

    /** @var list<array<string, mixed>> */
    public array $cache = [];

    public int $cacheDropped = 0;

    /** @var array<string, array{retrieved: int, created: int, updated: int, deleted: int, keys: list<mixed>}> */
    public array $models = [];

    /** @var list<array<string, mixed>> */
    public array $gates = [];

    /** @var list<int> */
    public array $gateStack = [];

    /** @var list<array{n: string, t: float, d: float|null}> */
    public array $marks = [];

    /** @var array<string, float> */
    private array $open = [];

    /** @var list<float> */
    public array $routeSpan = [];

    public function __construct(
        public readonly string $id,
        /** Момент, от которого считается время запроса (начало запроса в PHP, иначе вход в ядро). */
        public readonly float $origin,
        /** Вход в HttpKernel. */
        public readonly float $begin,
        public readonly int $maxQueries = 1000,
        public readonly int $maxNodes = 3000,
    ) {}

    /** Миллисекунды от начала запроса. */
    public function at(?float $now = null): float
    {
        return round((($now ?? microtime(true)) - $this->origin) * 1000, 3);
    }

    // ------------------------------------------------------------------ метки времени

    public function start(string $name): void
    {
        $this->open[$name] = microtime(true);
    }

    public function stop(string $name): void
    {
        $from = $this->open[$name] ?? null;

        if ($from === null) {
            return;
        }

        unset($this->open[$name]);
        $this->marks[] = ['n' => $name, 't' => $this->at($from), 'd' => round((microtime(true) - $from) * 1000, 3)];
    }

    // ------------------------------------------------------------------ дерево View

    public function enter(string $kind, string $name, ?string $file = null, array $vars = []): ?int
    {
        if (count($this->nodes) >= $this->maxNodes) {
            $this->nodesDropped++;

            return null;
        }

        $index = count($this->nodes);
        $this->nodes[] = [
            'k' => $kind,
            'n' => $name,
            'f' => $file,
            'p' => $this->nodeStack === [] ? null : end($this->nodeStack),
            's' => $this->at(),
            't0' => microtime(true),
            'd' => null,
            'cm' => 0.0,
            'v' => $vars,
            'x' => null,
        ];
        $this->nodeStack[] = $index;

        return $index;
    }

    public function leave(?int $index): void
    {
        if ($index === null || !isset($this->nodes[$index])) {
            return;
        }

        $node = &$this->nodes[$index];
        $node['d'] = round((microtime(true) - $node['t0']) * 1000, 3);
        unset($node['t0']);

        # Стек мог разойтись из-за исключения внутри шаблона: закрываем всё, что открыто выше этого узла.
        while ($this->nodeStack !== []) {
            $top = array_pop($this->nodeStack);

            if ($top === $index) {
                break;
            }

            if (isset($this->nodes[$top]['t0'])) {
                $this->nodes[$top]['d'] = round((microtime(true) - $this->nodes[$top]['t0']) * 1000, 3);
                unset($this->nodes[$top]['t0']);
            }
        }
    }

    /** Мгновенный узел без вложенности (например, попадание в @cache). */
    public function leaf(string $kind, string $name, ?string $mark = null): void
    {
        $index = $this->enter($kind, $name);

        if ($index !== null) {
            $this->nodes[$index]['x'] = $mark;
            $this->leave($index);
        }
    }

    public function currentView(): ?string
    {
        for ($i = count($this->nodeStack) - 1; $i >= 0; $i--) {
            $node = $this->nodes[$this->nodeStack[$i]];

            if (in_array($node['k'], ['root', 'view', 'include', 'component', 'extends'], true)) {
                return (string) $node['n'];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ места вызова

    /**
     * Кадры стека без внутренностей слоя, который вызывает запись (БД, Gate, Cache...).
     *
     * @param list<string> $skip подстроки путей, которые пропускаются
     * @return list<array{file: string, line: int, call: string, app: bool}>
     */
    public static function frames(array $skip, int $limit = 14): array
    {
        $out = [];
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60);
        $base = self::base();

        foreach ($trace as $frame) {
            $file = $frame['file'] ?? null;

            if ($file === null) {
                continue;
            }

            $norm = str_replace('\\', '/', $file);

            if (str_contains($norm, '/neo/Diagnostic/DebugBar/')) {
                continue;
            }

            foreach ($skip as $fragment) {
                if (str_contains($norm, $fragment)) {
                    continue 2;
                }
            }

            $call = isset($frame['class'])
                ? $frame['class'] . ($frame['type'] ?? '::') . $frame['function']
                : $frame['function'];

            $rel = $base !== '' && str_starts_with($norm, $base) ? ltrim(substr($norm, strlen($base)), '/') : $norm;

            $out[] = [
                'file' => $rel,
                'line' => (int) ($frame['line'] ?? 0),
                'call' => $call,
                # «Своё» место: код приложения и модулей. Ядро (neo/) и vendor — внутренности.
                'app' => !str_starts_with($rel, 'neo/') && !str_contains($rel, '/vendor/'),
            ];

            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private static ?string $base = null;

    private static function base(): string
    {
        if (self::$base !== null) {
            return self::$base;
        }

        try {
            return self::$base = rtrim(str_replace('\\', '/', base_path()), '/');
        } catch (\Throwable) {
            return self::$base = '';
        }
    }
}
