<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\System;

/**
 * Linux: метрики из /proc. Чтение нескольких маленьких файлов раз в секунду, без внешних процессов и расширений.
 *
 * Тики процессов считаются в USER_HZ = 100 (значение ядра по умолчанию на всех распространённых архитектурах).
 */
final class ProcfsProbe implements SystemProbe
{
    private const int HZ = 100;

    private const int TOP_EVERY = 2;

    private const int TOP_LIMIT = 8;

    /** @var array<string, array{0: int, 1: int}> имя счётчика («cpu», «cpu0»...) => [всего, простой] */
    private array $prevCpu = [];

    /** @var array<int, array{0: int, 1: float}> pid => [тики, время] */
    private array $prevProc = [];

    /** @var array<int, string> */
    private array $cmdCache = [];

    private int $calls = 0;

    /** @var list<array{pid: int, name: string, cpu: float, rss: int}> */
    private array $top = [];

    public function __construct(private readonly string $root = '/proc') {}

    public static function supported(string $root = '/proc'): bool
    {
        return is_readable($root . '/stat') && is_readable($root . '/meminfo');
    }

    public function name(): string
    {
        return 'procfs';
    }

    public function close(): void {}

    public function sample(array $pids): array
    {
        $now = microtime(true);
        [$cpu, $cores] = $this->cpu();

        $procs = [];
        $wanted = [];

        foreach ($pids as $pid) {
            # Сам процесс, его родитель и дед: так видны master/manager Swoole над воркерами.
            for ($i = 0, $p = $pid; $i < 3 && $p > 1; $i++) {
                $wanted[$p] = true;
                $info = $this->process($p, $now);

                if ($info === null) {
                    break;
                }

                $procs[$p] = $info;
                $p = (int) $info['ppid'];

                if ($p <= 1 || !str_contains($this->cmd($p), 'php')) {
                    break;
                }
            }
        }

        if ($this->calls++ % self::TOP_EVERY === 0) {
            $this->top = $this->scanTop($now);
        }

        $this->prevProc = array_intersect_key($this->prevProc, $wanted + array_flip(array_column($this->top, 'pid')));

        return [
            'cpu' => $cpu,
            'cores' => $cores,
            'mem' => $this->memory(),
            'load' => $this->load(),
            'procs' => $procs,
            'top' => $this->top,
        ];
    }

    /** @return array{0: float|null, 1: list<float>} */
    private function cpu(): array
    {
        $text = @file_get_contents($this->root . '/stat');

        if ($text === false) {
            return [null, []];
        }

        $total = null;
        $cores = [];

        foreach (explode("\n", $text) as $line) {
            if (!str_starts_with($line, 'cpu')) {
                continue;
            }

            $parts = preg_split('/\s+/', trim($line));
            $name = (string) array_shift($parts);
            $values = array_map('intval', array_slice($parts, 0, 8));
            $all = array_sum($values);
            $idle = ($values[3] ?? 0) + ($values[4] ?? 0);

            $prev = $this->prevCpu[$name] ?? null;
            $this->prevCpu[$name] = [$all, $idle];

            if ($prev === null || $all <= $prev[0]) {
                $busy = 0.0;
            } else {
                $busy = round(100 * (($all - $prev[0]) - ($idle - $prev[1])) / ($all - $prev[0]), 1);
            }

            if ($name === 'cpu') {
                $total = $prev === null ? null : $busy;
            } else {
                $cores[] = $busy;
            }
        }

        return [$total, $cores];
    }

    /** @return array{total: int, used: int, available: int, swap_total: int, swap_used: int}|null */
    private function memory(): ?array
    {
        $text = @file_get_contents($this->root . '/meminfo');

        if ($text === false) {
            return null;
        }

        $values = [];

        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^(\w+):\s+(\d+)/', $line, $m) === 1) {
                $values[$m[1]] = (int) $m[2] * 1024;
            }
        }

        $total = $values['MemTotal'] ?? 0;
        $available = $values['MemAvailable'] ?? (($values['MemFree'] ?? 0) + ($values['Cached'] ?? 0));

        return [
            'total' => $total,
            'used' => max(0, $total - $available),
            'available' => $available,
            'swap_total' => $values['SwapTotal'] ?? 0,
            'swap_used' => max(0, ($values['SwapTotal'] ?? 0) - ($values['SwapFree'] ?? 0)),
        ];
    }

    /** @return list<float>|null */
    private function load(): ?array
    {
        $text = @file_get_contents($this->root . '/loadavg');

        if ($text === false) {
            return null;
        }

        $parts = explode(' ', $text);

        return [(float) ($parts[0] ?? 0), (float) ($parts[1] ?? 0), (float) ($parts[2] ?? 0)];
    }

    /** @return array{ppid: int|null, name: string, cmd: string, cpu: float, rss: int, threads: int}|null */
    private function process(int $pid, float $now): ?array
    {
        $stat = $this->readStat($pid);

        if ($stat === null) {
            return null;
        }

        $ticks = $stat['ticks'];
        $prev = $this->prevProc[$pid] ?? null;
        $this->prevProc[$pid] = [$ticks, $now];

        $cpu = 0.0;

        if ($prev !== null && $now > $prev[1] && $ticks >= $prev[0]) {
            $cpu = round((($ticks - $prev[0]) / self::HZ) / ($now - $prev[1]) * 100, 1);
        }

        return [
            'ppid' => $stat['ppid'],
            'name' => $stat['name'],
            'cmd' => $this->cmd($pid),
            'cpu' => $cpu,
            'rss' => $this->rss($pid),
            'threads' => $stat['threads'],
        ];
    }

    /** @return array{name: string, ppid: int, ticks: int, threads: int}|null */
    private function readStat(int $pid): ?array
    {
        $text = @file_get_contents($this->root . '/' . $pid . '/stat');

        if ($text === false || $text === '') {
            return null;
        }

        # Имя процесса в скобках может содержать пробелы и скобки: ищем последнюю «)».
        $open = strpos($text, '(');
        $close = strrpos($text, ')');

        if ($open === false || $close === false) {
            return null;
        }

        $name = substr($text, $open + 1, $close - $open - 1);
        $fields = explode(' ', trim(substr($text, $close + 2)));

        # После «)»: state ppid ... utime(поле 14) stime(15) ... num_threads(20): индексы с учётом сдвига на 3.
        return [
            'name' => $name,
            'ppid' => (int) ($fields[1] ?? 0),
            'ticks' => (int) ($fields[11] ?? 0) + (int) ($fields[12] ?? 0),
            'threads' => (int) ($fields[17] ?? 1),
        ];
    }

    private function rss(int $pid): int
    {
        $text = @file_get_contents($this->root . '/' . $pid . '/status');

        if ($text !== false && preg_match('/^VmRSS:\s+(\d+)/m', $text, $m) === 1) {
            return (int) $m[1] * 1024;
        }

        return 0;
    }

    private function cmd(int $pid): string
    {
        if (!isset($this->cmdCache[$pid])) {
            if (count($this->cmdCache) > 512) {
                $this->cmdCache = [];
            }

            $raw = @file_get_contents($this->root . '/' . $pid . '/cmdline');
            $this->cmdCache[$pid] = $raw === false ? '' : mb_substr(trim(str_replace("\0", ' ', $raw)), 0, 120);
        }

        return $this->cmdCache[$pid];
    }

    /** @return list<array{pid: int, name: string, cpu: float, rss: int}> */
    private function scanTop(float $now): array
    {
        $rows = [];
        $dirs = @scandir($this->root) ?: [];
        $seen = 0;

        foreach ($dirs as $entry) {
            if ($entry === '' || !ctype_digit($entry)) {
                continue;
            }

            if (++$seen > 4000) {
                break; # потолок: на огромной машине полный перебор /proc каждые 2 с не нужен
            }

            $pid = (int) $entry;
            $stat = $this->readStat($pid);

            if ($stat === null) {
                continue;
            }

            $ticks = $stat['ticks'];
            $prev = $this->prevProc[$pid] ?? null;
            $this->prevProc[$pid] = [$ticks, $now];

            if ($prev === null || $now <= $prev[1] || $ticks < $prev[0]) {
                continue;
            }

            $cpu = round((($ticks - $prev[0]) / self::HZ) / ($now - $prev[1]) * 100, 1);

            if ($cpu > 0) {
                $rows[] = ['pid' => $pid, 'name' => $stat['name'], 'cpu' => $cpu, 'rss' => 0];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $b['cpu'] <=> $a['cpu']);
        $rows = array_slice($rows, 0, self::TOP_LIMIT);

        foreach ($rows as &$row) {
            $row['rss'] = $this->rss($row['pid']);
        }

        return $rows;
    }
}
