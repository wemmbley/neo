<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\System;

use Throwable;

/**
 * Windows (режим разработки): метрики через один долгоживущий вспомогательный процесс PowerShell.
 *
 * Помощник раз в секунду печатает JSON-строку (нагрузка ядер, память, процессы php*); демон читает её
 * неблокирующе. Запускается только в `serve:monitor` на Windows, приложению нагрузки не добавляет.
 * Если PowerShell недоступен или упал, замеры становятся пустыми, а демон продолжает работать.
 *
 * ВНИМАНИЕ: код написан без доступа к Windows и проверен только разбором готовых JSON-строк (см. тесты).
 */
final class WindowsProbe implements SystemProbe
{
    private const string SCRIPT = <<<'PS'
$ErrorActionPreference='SilentlyContinue'
while($true){
  $cpu=@(Get-CimInstance Win32_PerfFormattedData_PerfOS_Processor | Select-Object Name,PercentProcessorTime)
  $os=Get-CimInstance Win32_OperatingSystem | Select-Object TotalVisibleMemorySize,FreePhysicalMemory,TotalVirtualMemorySize,FreeVirtualMemory
  $ps=@(Get-Process | Where-Object { $_.ProcessName -like 'php*' } | Select-Object Id,ProcessName,CPU,WorkingSet64,@{n='T';e={$_.Threads.Count}})
  [pscustomobject]@{cpu=$cpu;os=$os;ps=$ps} | ConvertTo-Json -Compress -Depth 4
  [Console]::Out.Flush()
  Start-Sleep -Milliseconds 900
}
PS;

    /** @var resource|null */
    private $process = null;

    /** @var resource|null */
    private $stdout = null;

    private string $buffer = '';

    /** @var array<string, mixed>|null последняя разобранная строка */
    private ?array $last = null;

    private bool $failed = false;

    /** @var array<int, array{0: float, 1: float}> pid => [секунды CPU, время] */
    private array $prevProc = [];

    public function name(): string
    {
        return 'windows-powershell';
    }

    public function sample(array $pids): array
    {
        $this->start();
        $this->pump();

        if ($this->last === null) {
            return (new NullProbe())->sample($pids);
        }

        return self::convert($this->last, microtime(true), $this->prevProc);
    }

    public function close(): void
    {
        if (is_resource($this->stdout)) {
            @fclose($this->stdout);
        }

        if (is_resource($this->process)) {
            @proc_terminate($this->process);
            @proc_close($this->process);
        }

        $this->process = $this->stdout = null;
    }

    /**
     * Приводит JSON помощника к формату SystemProbe. Вынесено в статику для тестов без Windows.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{0: float, 1: float}> $prev
     * @return array<string, mixed>
     */
    public static function convert(array $data, float $now, array &$prev): array
    {
        $cores = [];
        $total = null;

        foreach (self::list($data['cpu'] ?? []) as $row) {
            $name = (string) ($row['Name'] ?? '');
            $value = (float) ($row['PercentProcessorTime'] ?? 0);

            if ($name === '_Total') {
                $total = $value;
            } elseif ($name !== '') {
                $cores[(int) $name] = $value;
            }
        }

        ksort($cores);

        $os = is_array($data['os'] ?? null) ? $data['os'] : [];
        $mem = null;

        if (isset($os['TotalVisibleMemorySize'])) {
            $totalKb = (int) $os['TotalVisibleMemorySize'];
            $freeKb = (int) ($os['FreePhysicalMemory'] ?? 0);
            $swapTotal = max(0, (int) ($os['TotalVirtualMemorySize'] ?? 0) - $totalKb);
            $swapFree = max(0, (int) ($os['FreeVirtualMemory'] ?? 0) - $freeKb);

            $mem = [
                'total' => $totalKb * 1024,
                'used' => max(0, $totalKb - $freeKb) * 1024,
                'available' => $freeKb * 1024,
                'swap_total' => $swapTotal * 1024,
                'swap_used' => max(0, $swapTotal - $swapFree) * 1024,
            ];
        }

        $procs = [];
        $top = [];

        foreach (self::list($data['ps'] ?? []) as $row) {
            $pid = (int) ($row['Id'] ?? 0);

            if ($pid <= 0) {
                continue;
            }

            $seconds = (float) ($row['CPU'] ?? 0);
            $before = $prev[$pid] ?? null;
            $prev[$pid] = [$seconds, $now];
            $cpu = 0.0;

            if ($before !== null && $now > $before[1] && $seconds >= $before[0]) {
                $cpu = round(($seconds - $before[0]) / ($now - $before[1]) * 100, 1);
            }

            $procs[$pid] = [
                'ppid' => null,
                'name' => (string) ($row['ProcessName'] ?? 'php'),
                'cmd' => (string) ($row['ProcessName'] ?? 'php'),
                'cpu' => $cpu,
                'rss' => (int) ($row['WorkingSet64'] ?? 0),
                'threads' => (int) ($row['T'] ?? 1),
            ];

            $top[] = ['pid' => $pid, 'name' => $procs[$pid]['name'], 'cpu' => $cpu, 'rss' => $procs[$pid]['rss']];
        }

        usort($top, static fn (array $a, array $b): int => $b['cpu'] <=> $a['cpu']);

        return [
            'cpu' => $total,
            'cores' => array_values($cores),
            'mem' => $mem,
            'load' => null,
            'procs' => $procs,
            'top' => array_slice($top, 0, 8),
        ];
    }

    /**
     * ConvertTo-Json отдаёт одиночный элемент объектом, а не массивом из одного элемента: приводим к списку.
     *
     * @return list<array<string, mixed>>
     */
    private static function list(mixed $value): array
    {
        if (!is_array($value) || $value === []) {
            return [];
        }

        return array_is_list($value) ? $value : [$value];
    }

    private function start(): void
    {
        if ($this->process !== null || $this->failed) {
            return;
        }

        try {
            $command = ['powershell', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-Command', self::SCRIPT];
            $pipes = [];
            $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, null, null, ['bypass_shell' => true]);

            if (!is_resource($process)) {
                $this->failed = true;

                return;
            }

            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            $this->process = $process;
            $this->stdout = $pipes[1];
        } catch (Throwable) {
            $this->failed = true;
        }
    }

    private function pump(): void
    {
        if ($this->stdout === null) {
            return;
        }

        $chunk = @fread($this->stdout, 65536);

        if ($chunk !== false && $chunk !== '') {
            $this->buffer .= $chunk;
        } elseif (is_resource($this->process)) {
            $status = proc_get_status($this->process);

            if (!$status['running']) {
                $this->close();
                $this->failed = true; # PowerShell завершился: повторно не стартуем, чтобы не крутить процессы
            }
        }

        while (($eol = strpos($this->buffer, "\n")) !== false) {
            $line = trim(substr($this->buffer, 0, $eol));
            $this->buffer = substr($this->buffer, $eol + 1);
            $decoded = $line === '' ? null : json_decode($line, true);

            if (is_array($decoded)) {
                $this->last = $decoded;
            }
        }

        if (strlen($this->buffer) > 1_000_000) {
            $this->buffer = '';
        }
    }
}
