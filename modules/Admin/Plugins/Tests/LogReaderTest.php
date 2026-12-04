<?php

declare(strict_types=1);

use Modules\Admin\Plugins\Logs\LogReader;
use Neo\Information\Logger\Drivers\SingleReportDriver;

/*
 * Не запускались при написании (в среде разработки не было PHP): прогоните `php cli test` перед выкаткой.
 * Лог пишется настоящим драйвером фреймворка, чтобы парсер проверялся на реальном формате, а не на выдуманном.
 */

function log_dir(): string
{
    $dir = sys_get_temp_dir() . '/neo-logreader-' . bin2hex(random_bytes(4));
    mkdir($dir, 0775, true);

    return $dir;
}

it('parses message and json context written by FileReportDriver', function () {
    $dir = log_dir();
    (new SingleReportDriver(['path' => $dir . '/app.log']))->error('Server Error', ['ip' => '203.0.113.7', 'method' => 'POST', 'path' => '/pay']);

    $reader = new LogReader($dir);
    $page = $reader->page($dir . '/app.log', [], null, 10);

    expect($page['entries'])->toHaveCount(1);
    expect($page['entries'][0]['level'])->toBe('error');
    expect($page['entries'][0]['message'])->toBe('Server Error');
    expect($page['entries'][0]['ip'])->toBe('203.0.113.7');
    expect($page['entries'][0]['path'])->toBe('/pay');
    expect($page['next'])->toBeNull();
});

it('keeps multi-line messages in one entry', function () {
    $dir = log_dir();
    $driver = new SingleReportDriver(['path' => $dir . '/app.log']);
    $driver->error("first line\nsecond line", ['ip' => '1.1.1.1']);
    $driver->info('after');

    $entries = (new LogReader($dir))->page($dir . '/app.log', [], null, 10)['entries'];

    expect($entries)->toHaveCount(2);
    expect($entries[0]['message'])->toBe('after');
    expect($entries[1]['message'])->toBe("first line\nsecond line");
});

it('paginates newest first without gaps or repeats', function () {
    $dir = log_dir();
    $driver = new SingleReportDriver(['path' => $dir . '/app.log']);

    for ($i = 1; $i <= 500; $i++) {
        $driver->info("entry {$i}", ['n' => $i]);
    }

    $reader = new LogReader($dir);
    $seen = [];
    $before = null;

    do {
        $page = $reader->page($dir . '/app.log', [], $before, 37);

        foreach ($page['entries'] as $entry) {
            $seen[] = $entry['context']['n'];
        }

        $before = $page['next'];
    } while ($before !== null);

    expect($seen)->toBe(range(500, 1));
});

it('filters by level and ip', function () {
    $dir = log_dir();
    $driver = new SingleReportDriver(['path' => $dir . '/app.log']);
    $driver->info('ok', ['ip' => '10.0.0.1']);
    $driver->error('bad', ['ip' => '10.0.0.2']);
    $driver->error('worse', ['ip' => '10.0.0.1']);

    $reader = new LogReader($dir);

    expect($reader->page($dir . '/app.log', ['level' => 'error'], null, 10)['entries'])->toHaveCount(2);
    expect($reader->page($dir . '/app.log', ['ip' => '10.0.0.1'], null, 10)['entries'])->toHaveCount(2);
    expect($reader->page($dir . '/app.log', ['level' => 'error', 'ip' => '10.0.0.1'], null, 10)['entries'])->toHaveCount(1);
});

it('only resolves files from the log directory', function () {
    $dir = log_dir();
    file_put_contents($dir . '/app.log', '');

    $reader = new LogReader($dir);

    expect($reader->resolve('app.log'))->not->toBeNull();
    expect($reader->resolve('../../etc/passwd'))->toBeNull();
    expect($reader->resolve('app.log/../app.log'))->toBeNull();
});
