<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Engine\SharedReader;
use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\MemoryBootstrap;
use Neo\Information\Memory\MemoryManager;

function direct_ready(): bool
{
    return memory_can_spawn() && MemoryBootstrap::available();
}

function direct_manager(object $d, array $extra = []): MemoryManager
{
    return new MemoryManager(new MemorySettings(array_replace_recursive($d->config, $extra), $d->dir));
}

test('прямое чтение из shm видит записи демона, перезапись, удаление и TTL', function () {
    if (!direct_ready()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['engine' => 'shm', 'snapshot' => ['enabled' => false]]);
    $writer = $d->manager;
    $reader = direct_manager($d);

    $writer->put('a', 1);
    $writer->put('rows', [['id' => 1], ['id' => 2]]);
    $writer->put('big', str_repeat('Ж', 100_000));

    expect($reader->get('a'))->toBe(1);
    expect($reader->get('rows')[1]['id'])->toBe(2);
    expect(strlen($reader->get('big')))->toBe(200_000);
    expect($reader->has('a'))->toBeTrue();
    expect($reader->has('нет'))->toBeFalse();
    expect($reader->many(['a', 'нет', 'rows']))->toHaveCount(2);

    $writer->put('a', 'другое значение подлиннее');
    expect($reader->get('a'))->toBe('другое значение подлиннее');

    $writer->delete('a');
    expect($reader->get('a', 'пусто'))->toBe('пусто');

    $writer->put('ttl', 'x', 1);
    expect($reader->get('ttl'))->toBe('x');
    sleep(2);
    expect($reader->get('ttl'))->toBeNull();

    ($d->stop)();
});

test('прямое чтение действительно идёт мимо сокета, а мёртвый демон не обслуживается вечно', function () {
    if (!direct_ready()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['engine' => 'shm', 'snapshot' => ['enabled' => false]]);
    $d->manager->put('k', 'v');

    $direct = direct_manager($d);
    $socket = direct_manager($d, ['direct_read' => false]);

    expect($direct->get('k'))->toBe('v');
    expect($socket->get('k'))->toBe('v');

    # Штатная остановка обнуляет heartbeat: читатель сдаётся, сокет мёртв, и это честная ошибка, а не старые данные.
    $d->manager->disconnect();
    ($d->stop)();
    sleep(2); # читатель перепроверяет heartbeat раз в секунду

    $threw = false;

    try {
        direct_manager($d)->get('k');
    } catch (MemoryConnectionException) {
        $threw = true;
    }

    expect($threw)->toBeTrue();
});

test('kill -9 демона: shm цела, а после старта нового демона прямое чтение снова работает', function () {
    if (!direct_ready()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['engine' => 'shm', 'snapshot' => ['enabled' => false]]);
    $d->manager->put('live', 'data');
    ($d->kill)();

    # Пока heartbeat свежий, чтение из уцелевшего сегмента не требует демона.
    expect(direct_manager($d)->get('live'))->toBe('data');

    ($d->start)();
    expect(direct_manager($d)->get('live'))->toBe('data');

    ($d->stop)();
});

test('direct_read=false отключает чтение из shm, а удалённый tcp-демон его не использует', function () {
    if (!direct_ready()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['engine' => 'shm', 'snapshot' => ['enabled' => false]]);
    $d->manager->put('k', 'v');
    ($d->kill)();

    $threw = false;

    try {
        direct_manager($d, ['direct_read' => false])->get('k');
    } catch (MemoryConnectionException) {
        $threw = true;
    }

    expect($threw)->toBeTrue();

    $remote = direct_manager($d, ['transport' => 'tcp', 'transports' => ['tcp' => ['host' => '192.0.2.1', 'token' => 't']]]);
    $threw = false;

    try {
        $remote->get('k');
    } catch (MemoryConnectionException) {
        $threw = true;
    }

    expect($threw)->toBeTrue();

    ($d->start)();
    ($d->stop)();
});

test('читатель не отдаёт порванные записи под конкурентной записью', function () {
    if (!direct_ready() || !function_exists('pcntl_fork')) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['engine' => 'shm', 'size' => 1 << 20, 'snapshot' => ['enabled' => false]]);
    $writer = $d->manager;

    for ($i = 0; $i < 100; $i++) {
        $len = random_int(1, 3000);
        $writer->put("k{$i}", str_repeat(chr($len % 250 + 1), $len));
    }

    $key = (int) $d->config['shm_key'];
    $pid = pcntl_fork();

    if ($pid === 0) {
        SharedReader::reset();
        $reader = SharedReader::for($key);
        $bad = 0;
        $until = microtime(true) + 1.5;

        while (microtime(true) < $until) {
            for ($j = 0; $j < 500; $j++) {
                $hit = $reader->get('k' . random_int(0, 99));

                if (!is_array($hit)) {
                    continue;
                }

                $body = substr($hit[0], 1);
                $len = strlen($body);

                if ($len === 0 || $body !== str_repeat($body[0], $len) || ord($body[0]) !== $len % 250 + 1) {
                    $bad++;
                }
            }
        }

        exit($bad === 0 ? 0 : 1);
    }

    $until = microtime(true) + 1.5;

    while (microtime(true) < $until) {
        $len = random_int(1, 3000);
        $writer->put('k' . random_int(0, 99), str_repeat(chr($len % 250 + 1), $len));
    }

    pcntl_waitpid($pid, $status);
    expect(pcntl_wexitstatus($status))->toBe(0);

    ($d->stop)();
});
