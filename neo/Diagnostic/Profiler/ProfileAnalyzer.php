<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

use Neo\Foundation\Kernel\ProfilerDependencyResolver;

/**
 * Превращает сырые данные профилировщика в компактный отчёт для интерфейса.
 *
 * Формат отчёта (времена в миллисекундах, память в байтах):
 *
 *   mode   xhprof | container
 *   meta   wt, cpu, mu, pmu, functions, calls, ...
 *   flat   функции по собственному времени: n, ct, wt (с вложенными), ewt (своё), cpu, ecpu, mu, emu, pct
 *   tree   дерево вызовов: n (имя), v (время с вложенными), s (своё), c (вызовов), m (память), ch (дети)
 *
 * xhprof хранит не дерево, а агрегированные рёбра «родитель==>потомок». Дерево восстанавливается от корня:
 * время потомка берётся по ребру, а вложенные вызовы потомка масштабируются на долю этого ребра в общем
 * времени потомка (так же поступают speedscope и xhprof_html). Мелочь ниже порога схлопывается в «ещё N».
 */
final class ProfileAnalyzer
{
    private const int FLAT_LIMIT = 300;

    private const int TREE_LIMIT = 1500;

    private const int DEPTH_LIMIT = 48;

    /** Собственные вызовы профилировщика в профиль не попадают. */
    private const array OWN = ['xhprof_disable', 'xhprof_enable', 'tideways_xhprof_disable', 'tideways_xhprof_enable'];

    /**
     * @param array<string, array<string, int|float>> $raw результат xhprof_disable()
     * @param array{base?: string, driver?: string|null, version?: string|null, flags?: list<string>} $options
     * @return array<string, mixed>
     */
    public static function fromXhprof(array $raw, array $options = []): array
    {
        $base = rtrim(str_replace('\\', '/', (string) ($options['base'] ?? '')), '/');

        $nodes = [];
        $edges = [];
        $hasParent = [];

        foreach ($raw as $key => $m) {
            if (!is_array($m)) {
                continue;
            }

            $key = (string) $key;
            [$parent, $child] = str_contains($key, '==>') ? explode('==>', $key, 2) : [null, $key];

            if (in_array($child, self::OWN, true)) {
                continue;
            }

            $child = self::name($child, $base);
            $parent = $parent === null ? null : self::name($parent, $base);

            $metric = [
                'ct' => (int) ($m['ct'] ?? 0),
                'wt' => (float) ($m['wt'] ?? 0),
                'cpu' => (float) ($m['cpu'] ?? 0),
                'mu' => (float) ($m['mu'] ?? 0),
            ];

            self::add($nodes[$child], $metric);

            if ($parent !== null) {
                self::add($edges[$parent][$child], $metric);
                $hasParent[$child] = true;
            }
        }

        $withCpu = isset($options['flags']) ? in_array('cpu', $options['flags'], true) : self::anyKey($raw, 'cpu');
        $withMemory = isset($options['flags']) ? in_array('memory', $options['flags'], true) : self::anyKey($raw, 'mu');

        # Корень: функции без родителя (обычно main()).
        $roots = array_values(array_filter(array_keys($nodes), static fn (string $n): bool => !isset($hasParent[$n])));
        $total = 0.0;
        $totalCpu = 0.0;
        $peak = 0.0;

        foreach ($roots as $r) {
            $total = max($total, $nodes[$r]['wt']);
            $totalCpu = max($totalCpu, $nodes[$r]['cpu']);
        }

        foreach ($raw as $m) {
            $peak = max($peak, (float) ($m['pmu'] ?? 0));
        }

        # Своё время = всё минус время прямых потомков.
        $flat = [];
        $calls = 0;

        foreach ($nodes as $name => $n) {
            $cw = $cc = $cm = 0.0;

            foreach ($edges[$name] ?? [] as $e) {
                $cw += $e['wt'];
                $cc += $e['cpu'];
                $cm += $e['mu'];
            }

            $calls += $n['ct'];
            $flat[] = [
                'n' => $name,
                'ct' => $n['ct'],
                'wt' => self::ms($n['wt']),
                'ewt' => self::ms(max(0.0, $n['wt'] - $cw)),
                'cpu' => self::ms($n['cpu']),
                'ecpu' => self::ms(max(0.0, $n['cpu'] - $cc)),
                'mu' => (int) $n['mu'],
                'emu' => (int) ($n['mu'] - $cm),
                'pct' => $total > 0 ? round(max(0.0, $n['wt'] - $cw) / $total * 100, 2) : 0.0,
            ];
        }

        usort($flat, static fn (array $a, array $b): int => $b['ewt'] <=> $a['ewt']);

        $tree = self::tree($roots, $nodes, $edges, $total);

        return [
            'mode' => 'xhprof',
            'meta' => [
                'wt' => self::ms($total),
                'cpu' => $withCpu ? self::ms($totalCpu) : null,
                'mu' => $withMemory ? (int) ($nodes[$roots[0] ?? '']['mu'] ?? 0) : null,
                'pmu' => $withMemory ? (int) $peak : null,
                'functions' => count($nodes),
                'calls' => $calls,
                'driver' => $options['driver'] ?? null,
                'version' => $options['version'] ?? null,
            ],
            'flat' => array_slice($flat, 0, self::FLAT_LIMIT),
            'tree' => $tree,
        ];
    }

    /**
     * Профиль контейнера: резолвы и вызовы сервисов.
     *
     * @return array<string, mixed>
     */
    public static function fromContainer(ProfilerDependencyResolver $profiler): array
    {
        $stats = $profiler->getStatistics();
        $trace = array_values(array_filter($profiler->getTrace(), 'is_array'));

        $root = ['n' => 'container', 'v' => 0.0, 's' => 0.0, 'c' => 1, 'm' => 0, 'ch' => []];
        $stack = [&$root];

        foreach ($trace as $op) {
            $depth = (int) $op['depth'];

            while (count($stack) > $depth + 1) {
                array_pop($stack);
            }

            $parent = &$stack[count($stack) - 1];
            $label = ($op['operation'] === 'call' ? '→ ' : '') . $op['name'];

            $parent['ch'][] = [
                'n' => $label,
                'v' => round((float) $op['time'], 3),
                's' => round((float) $op['self_time'], 3),
                'c' => 1,
                'm' => (int) $op['memory'],
                'ch' => [],
            ];

            $stack[] = &$parent['ch'][array_key_last($parent['ch'])];
            unset($parent);

            if ($depth === 0) {
                $root['v'] += (float) $op['time'];
            }
        }

        unset($stack);

        $root['v'] = round($root['v'], 3);
        $root['s'] = 0.0;
        $total = max(1e-9, (float) $stats['total_time']);

        $flat = [];

        foreach ($stats['classes'] as $name => $c) {
            $flat[] = [
                'n' => (string) $name,
                'ct' => (int) $c['count'],
                'wt' => round((float) $c['total_time'], 3),
                'ewt' => round((float) $c['self_time'], 3),
                'cpu' => null,
                'ecpu' => null,
                'mu' => null,
                'emu' => null,
                'pct' => round((float) $c['self_time'] / $total * 100, 2),
            ];
        }

        usort($flat, static fn (array $a, array $b): int => $b['ewt'] <=> $a['ewt']);

        return [
            'mode' => 'container',
            'meta' => [
                'wt' => round((float) $stats['total_time'], 3),
                'cpu' => null,
                'mu' => (int) $stats['total_memory_delta'],
                'pmu' => (int) $stats['peak_memory'],
                'functions' => count($stats['classes']),
                'calls' => (int) $stats['total_resolutions'] + (int) $stats['total_calls'],
                'failed' => (int) $stats['failed_resolutions'],
                'depth' => (int) $stats['max_depth'],
                'truncated' => ((int) $stats['total_resolutions'] + (int) $stats['total_calls']) > count($trace),
            ],
            'flat' => array_slice($flat, 0, self::FLAT_LIMIT),
            'tree' => $root,
        ];
    }

    /**
     * @param list<string> $roots
     * @param array<string, array<string, float|int>> $nodes
     * @param array<string, array<string, array<string, float|int>>> $edges
     * @return array<string, mixed>
     */
    private static function tree(array $roots, array $nodes, array $edges, float $total): array
    {
        if ($roots === []) {
            return ['n' => 'main()', 'v' => 0.0, 's' => 0.0, 'c' => 0, 'm' => 0, 'ch' => []];
        }

        # Порог растёт, пока дерево не уложится в лимит узлов.
        $threshold = max($total * 0.001, 1.0);

        for ($try = 0; $try < 12; $try++) {
            $count = 0;

            try {
                $children = [];

                foreach ($roots as $r) {
                    $children[] = self::node($r, $nodes[$r], 1.0, $nodes, $edges, $threshold, $count, [], 0);
                }

                if (count($children) === 1) {
                    return $children[0];
                }

                return [
                    'n' => 'main()',
                    'v' => self::ms($total),
                    's' => 0.0,
                    'c' => 1,
                    'm' => 0,
                    'ch' => $children,
                ];
            } catch (TreeTooLarge) {
                $threshold *= 2;
            }
        }

        return ['n' => $roots[0], 'v' => self::ms($total), 's' => self::ms($total), 'c' => 1, 'm' => 0, 'ch' => []];
    }

    /**
     * @param array<string, float|int> $metric показатели ребра, приведшего в узел
     * @param array<string, array<string, float|int>> $nodes
     * @param array<string, array<string, array<string, float|int>>> $edges
     * @param array<string, true> $path
     * @return array<string, mixed>
     */
    private static function node(string $name, array $metric, float $scale, array $nodes, array $edges, float $threshold, int &$count, array $path, int $depth): array
    {
        if (++$count > self::TREE_LIMIT) {
            throw new TreeTooLarge();
        }

        $inScale = $scale;
        $time = (float) $metric['wt'] * $inScale;
        $path[$name] = true;
        $children = [];
        $childTime = 0.0;
        $hidden = 0;
        $hiddenTime = 0.0;

        if ($depth < self::DEPTH_LIMIT && isset($edges[$name])) {
            $own = max(1.0, (float) $nodes[$name]['wt']);
            $scale = $time / $own;

            uasort($edges[$name], static fn (array $a, array $b): int => $b['wt'] <=> $a['wt']);

            foreach ($edges[$name] as $child => $edge) {
                $v = (float) $edge['wt'] * $scale;
                $childTime += $v;

                if (isset($path[$child]) || $v < $threshold) {
                    $hidden++;
                    $hiddenTime += $v;

                    continue;
                }

                $children[] = self::node($child, $edge, $scale, $nodes, $edges, $threshold, $count, $path, $depth + 1);
            }
        }

        if ($hidden > 0) {
            $children[] = [
                'n' => '… ещё ' . $hidden,
                'v' => self::ms($hiddenTime),
                's' => self::ms($hiddenTime),
                'c' => $hidden,
                'm' => 0,
                'ch' => [],
                'x' => 1,
            ];
        }

        return [
            'n' => $name,
            'v' => self::ms($time),
            's' => self::ms(max(0.0, $time - $childTime)),
            'c' => max(1, (int) round((int) $metric['ct'] * $inScale)),
            'm' => (int) ((float) $metric['mu'] * $inScale),
            'ch' => $children,
        ];
    }

    /** @param array<string, float|int>|null $slot */
    private static function add(?array &$slot, array $m): void
    {
        $slot ??= ['ct' => 0, 'wt' => 0.0, 'cpu' => 0.0, 'mu' => 0.0];

        foreach (['ct', 'wt', 'cpu', 'mu'] as $k) {
            $slot[$k] += $m[$k];
        }
    }

    /** @param array<string, mixed> $raw */
    private static function anyKey(array $raw, string $key): bool
    {
        foreach ($raw as $m) {
            return is_array($m) && array_key_exists($key, $m);
        }

        return false;
    }

    /** Имя без абсолютных путей: `run_init::/var/www/app/a.php` → `run_init::app/a.php`. */
    private static function name(string $name, string $base): string
    {
        if ($base === '') {
            return $name;
        }

        $normalized = str_replace('\\', '/', $name);

        if (str_contains($normalized, $base . '/') && preg_match('~^(run_init|include|include_once|require|require_once|eval)::~', $normalized) === 1) {
            return str_replace($base . '/', '', $normalized);
        }

        return $name;
    }

    /** Микросекунды xhprof в миллисекунды. */
    private static function ms(float $microseconds): float
    {
        return round($microseconds / 1000, 3);
    }
}
