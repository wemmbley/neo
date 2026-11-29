<?php

declare(strict_types=1);

use Neo\Network\UDP\Server\Monitor\System\NullProbe;
use Neo\Network\UDP\Server\Monitor\System\ProbeFactory;
use Neo\Network\UDP\Server\Monitor\System\ProcfsProbe;
use Neo\Network\UDP\Server\Monitor\System\WindowsProbe;

function fakeProc(int $user, int $idle, int $core0User, int $core0Idle, int $procTicks): string
{
    $root = sys_get_temp_dir() . '/neo_proc_' . bin2hex(random_bytes(4));
    mkdir($root . '/321', 0777, true);
    mkdir($root . '/320', 0777, true);

    file_put_contents($root . '/stat', "cpu  $user 0 0 $idle 0 0 0 0 0 0\ncpu0 $core0User 0 0 $core0Idle 0 0 0 0 0 0\n");
    file_put_contents($root . '/meminfo', "MemTotal:       8000000 kB\nMemFree:        1000000 kB\nMemAvailable:   5000000 kB\nSwapTotal:      2000000 kB\nSwapFree:       1500000 kB\n");
    file_put_contents($root . '/loadavg', "0.50 0.40 0.30 1/200 999\n");
    // «php (worker) x» с пробелом и скобками в имени: проверяем разбор по последней «)».
    file_put_contents($root . '/321/stat', "321 (php (worker) x) S 320 321 321 0 -1 4194560 100 0 0 0 $procTicks 0 0 0 20 0 3 0 100 1000 500 0\n");
    file_put_contents($root . '/321/status', "Name:\tphp\nVmRSS:\t   20480 kB\n");
    file_put_contents($root . '/321/cmdline', "php\0cli\0serve\0");
    file_put_contents($root . '/320/stat', "320 (php) S 1 320 320 0 -1 4194560 100 0 0 0 5 0 0 0 20 0 1 0 100 1000 500 0\n");
    file_put_contents($root . '/320/status', "Name:\tphp\nVmRSS:\t   10240 kB\n");
    file_put_contents($root . '/320/cmdline', "php\0cli\0serve\0--workers=2\0");

    return $root;
}

function removeDir(string $dir): void
{
    foreach (scandir($dir) as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }

        is_dir("$dir/$e") ? removeDir("$dir/$e") : unlink("$dir/$e");
    }

    rmdir($dir);
}

it('ProcfsProbe считает нагрузку ядер, память, load и процесс с родителем из /proc', function () {
    $root = fakeProc(100, 900, 50, 450, 1000);
    $probe = new ProcfsProbe($root);

    $first = $probe->sample([321]);
    expect($first['cpu'])->toBeNull(); // первый замер: нет предыдущего, считать дельту не из чего

    // Прошло 100 тиков: из них 60 в работе на общем счётчике и 25 на ядре 0.
    file_put_contents($root . '/stat', "cpu  160 0 0 940 0 0 0 0 0 0\ncpu0 75 0 0 475 0 0 0 0 0 0\n");
    usleep(50_000);

    $s = $probe->sample([321]);

    expect($s['cpu'])->toBe(60.0);
    expect($s['cores'])->toBe([50.0]);
    expect($s['mem']['total'])->toBe(8_000_000 * 1024);
    expect($s['mem']['available'])->toBe(5_000_000 * 1024);
    expect($s['mem']['used'])->toBe(3_000_000 * 1024);
    expect($s['mem']['swap_used'])->toBe(500_000 * 1024);
    expect($s['load'])->toBe([0.5, 0.4, 0.3]);
    expect($s['procs'][321]['name'])->toBe('php (worker) x');
    expect($s['procs'][321]['ppid'])->toBe(320);
    expect($s['procs'][321]['threads'])->toBe(3);
    expect($s['procs'][321]['rss'])->toBe(20480 * 1024);
    expect($s['procs'][321]['cmd'])->toBe('php cli serve');
    expect($s['procs'])->toHaveKey(320); // родитель-php тоже показан

    removeDir($root);
});

it('ProcfsProbe не падает, если процесс исчез между замерами', function () {
    $root = fakeProc(10, 90, 5, 45, 1);
    $probe = new ProcfsProbe($root);
    $probe->sample([321]);

    removeDir($root . '/321');

    $s = $probe->sample([321]);

    expect($s['procs'])->not->toHaveKey(321);

    removeDir($root);
});

it('WindowsProbe приводит JSON PowerShell к общему формату, включая одиночные объекты вместо массивов', function () {
    $prev = [];
    $data = [
        'cpu' => [['Name' => '0', 'PercentProcessorTime' => 20], ['Name' => '1', 'PercentProcessorTime' => 40], ['Name' => '_Total', 'PercentProcessorTime' => 30]],
        'os' => ['TotalVisibleMemorySize' => 16_000_000, 'FreePhysicalMemory' => 6_000_000, 'TotalVirtualMemorySize' => 24_000_000, 'FreeVirtualMemory' => 12_000_000],
        // ConvertTo-Json отдаёт единственный процесс объектом, а не списком из одного элемента.
        'ps' => ['Id' => 4321, 'ProcessName' => 'php', 'CPU' => 12.5, 'WorkingSet64' => 52_428_800, 'T' => 4],
    ];

    $a = WindowsProbe::convert($data, 100.0, $prev);
    expect($a['cpu'])->toBe(30.0);
    expect($a['cores'])->toBe([20.0, 40.0]);
    expect($a['mem']['used'])->toBe(10_000_000 * 1024);
    expect($a['mem']['total'])->toBe(16_000_000 * 1024);
    expect($a['procs'][4321]['rss'])->toBe(52_428_800);
    expect($a['procs'][4321]['cpu'])->toBe(0.0);

    $data['ps']['CPU'] = 13.5; // +1 с процессорного времени за 2 с стенового = 50%
    $b = WindowsProbe::convert($data, 102.0, $prev);
    expect($b['procs'][4321]['cpu'])->toBe(50.0);
    expect($b['top'][0]['pid'])->toBe(4321);
});

it('ProbeFactory выбирает источник по ОС и не подгружает чужой класс', function () {
    expect(ProbeFactory::make('win'))->toBeInstanceOf(WindowsProbe::class);
    expect(ProbeFactory::make('unix'))->toBeInstanceOf(PHP_OS_FAMILY === 'Linux' ? ProcfsProbe::class : NullProbe::class);
    expect((new NullProbe())->sample([1])['cpu'])->toBeNull();
});
