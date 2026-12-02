<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Cache\Stores\MemoryStore;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Exceptions\MemoryFullException;
use Neo\Information\Memory\MemoryBootstrap;
use Neo\Information\Memory\MemoryManager;

function memory_skip(): bool
{
    return !memory_can_spawn();
}

test('Memory:: через Unix-сокет: put/get/delete и типы значений', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $m = $d->manager;

    expect($m->put('myVar', 5))->toBeTrue();
    expect($m->get('myVar'))->toBe(5);
    expect($m->delete('myVar'))->toBe(1);
    expect($m->get('myVar', 'нет'))->toBe('нет');

    $m->put('rows', [['id' => 1, 'name' => 'Анна'], ['id' => 2, 'name' => 'Борис']]);
    expect($m->get('rows')[1]['name'])->toBe('Борис');
    expect($m->get('obj') ?? null)->toBeNull();

    $m->put('big', str_repeat('Ж', 1_000_000));
    expect(strlen($m->get('big')))->toBe(2_000_000);

    expect($m->increment('hits'))->toBe(1);
    expect($m->increment('hits', 9))->toBe(10);
    expect($m->add('hits', 0))->toBeFalse();
    expect($m->remember('calc', 60, fn () => 'dorogo'))->toBe('dorogo');
    expect($m->remember('calc', 60, fn () => 'drugoe'))->toBe('dorogo');

    $m->putMany(['a:1' => 1, 'a:2' => 2, 'b:1' => 3]);
    expect($m->many(['a:1', 'a:2', 'zz']))->toBe(['a:1' => 1, 'a:2' => 2]);
    expect($m->flushPrefix('a:'))->toBe(2);
    expect($m->has('b:1'))->toBeTrue();

    expect($m->stats()['table']['engine'])->toBe('array');

    ($d->stop)();
});

test('Memory:: срок жизни: ttl, expire, истечение', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $m = $d->manager;

    $m->put('short', 'v', 1);
    expect($m->ttl('short') <= 1)->toBeTrue();
    expect($m->ttl('nope'))->toBeNull();
    $m->put('forever', 'v');
    expect($m->ttl('forever'))->toBe(-1);
    expect($m->expire('forever', 100))->toBeTrue();
    expect($m->ttl('forever'))->toBeGreaterThan(90);

    $m->put('dead', 'v', 0);
    expect($m->has('dead'))->toBeFalse();

    sleep(2);
    expect($m->get('short'))->toBeNull();

    ($d->stop)();
});

test('Memory:: недоступный демон — MemoryConnectionException, а Cache-стор молчит', function () {
    $dir = memory_tmp_dir();
    $settings = new MemorySettings(['transport' => 'unix', 'transports' => ['unix' => ['path' => $dir . '/none.sock']]], $dir);
    $manager = new MemoryManager($settings);

    expect(fn () => $manager->get('x'))->toThrow(MemoryConnectionException::class);
    expect($manager->ping())->toBeFalse();

    $quiet = new MemoryStore($manager, 'neo', true);
    expect($quiet->get('x', 'по умолчанию'))->toBe('по умолчанию');
    expect($quiet->put('x', 1))->toBeFalse();

    $loud = new MemoryStore($manager, 'neo', false);
    expect(fn () => $loud->get('x'))->toThrow(MemoryConnectionException::class);
});

test('TCP-транспорт требует токен, а чужой токен отвергается', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['transport' => 'tcp', 'transports' => ['tcp' => ['token' => 'sekret']]]);
    expect($d->manager->put('k', 'v'))->toBeTrue();
    expect($d->manager->get('k'))->toBe('v');

    $wrong = new MemoryManager(new MemorySettings(
        ['transport' => 'tcp', 'transports' => ['tcp' => ['port' => $d->config['transports']['tcp']['port'], 'token' => 'wrong']]],
        $d->dir,
    ));
    expect(fn () => $wrong->get('k'))->toThrow(MemoryConnectionException::class);

    $none = new MemoryManager(new MemorySettings(
        ['transport' => 'tcp', 'transports' => ['tcp' => ['port' => $d->config['transports']['tcp']['port'], 'token' => '']]],
        $d->dir,
    ));
    expect(fn () => $none->get('k'))->toThrow(MemoryException::class);

    ($d->stop)();
});

test('Демон отказывается слушать чужой адрес без токена', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $dir = memory_tmp_dir();
    $server = new Neo\Information\Memory\Server\MemoryServer(new MemorySettings([
        'engine' => 'array',
        'transport' => 'tcp',
        'transports' => ['tcp' => ['host' => '0.0.0.0', 'port' => 39555, 'token' => '']],
        'snapshot' => ['enabled' => false],
    ], $dir));

    expect(fn () => $server->start())->toThrow(MemoryException::class);
});

test('HTTP-админка: health без токена, остальное по токену, stats/entry/flush', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['transports' => ['http' => ['enabled' => true, 'token' => 'adm']]]);
    $port = $d->config['transports']['http']['port'];
    $d->manager->put('probe', 42);

    $http = static fn (string $method, string $path, ?string $token = 'adm'): string => (string) @file_get_contents(
        "http://127.0.0.1:{$port}{$path}",
        false,
        stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'header' => $token ? "Authorization: Bearer {$token}\r\n" : '']]),
    );

    expect($http('GET', '/health', null))->toContain('"status":"ok"');
    expect($http('GET', '/stats', null))->toContain('нужен токен');
    expect($http('GET', '/stats', 'bad'))->toContain('нужен токен');
    expect(json_decode($http('GET', '/stats'), true)['table']['entries'])->toBe(1);
    expect($http('GET', '/entry?key=probe'))->toContain('"type":"int"');
    expect($http('GET', '/metrics'))->toContain('neo_memory_entries 1');
    expect($http('GET', '/keys?prefix=pro'))->toContain('probe');
    expect($http('GET', '/log'))->toContain('стартует');
    expect($http('DELETE', '/entry?key=probe'))->toContain('"deleted":true');
    expect($d->manager->has('probe'))->toBeFalse();

    $d->manager->put('x', 1);
    expect($http('POST', '/flush'))->toContain('"flushed":1');
    expect($http('GET', '/nowhere'))->toContain('неизвестный маршрут');

    ($d->stop)();
});

test('Снимок: состояние восстанавливается из sqlite после падения демона (array)', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['snapshot' => ['interval' => 3600]]);
    $d->manager->put('keep', ['важно' => true]);
    $d->manager->put('ttl', 'v', 3600);
    $d->manager->put('drop', 'x');
    $d->manager->delete('drop');
    expect($d->manager->save())->toContain('записано');

    ($d->kill)();
    @unlink($d->dir . '/m.sock');
    ($d->start)();

    expect($d->manager->get('keep'))->toBe(['важно' => true]);
    expect($d->manager->ttl('ttl'))->toBeGreaterThan(3000);
    expect($d->manager->has('drop'))->toBeFalse();
    expect(($d->log)())->toContain('восстановлено из sqlite');

    ($d->stop)();
});

test('shm: данные переживают падение демона без sqlite', function () {
    if (memory_skip() || !MemoryBootstrap::available()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['engine' => 'shm', 'snapshot' => ['enabled' => false]]);
    $d->manager->put('survivor', 'жив');

    ($d->kill)();
    @unlink($d->dir . '/m.sock');
    ($d->start)();

    expect($d->manager->get('survivor'))->toBe('жив');
    expect($d->manager->stats()['table']['recovered'])->toBeTrue();

    ($d->stop)();
});

test('Переполнение арены: MemoryFullException, демон продолжает жить', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['size' => 1024 * 1024, 'max_value' => 400_000]);
    $m = $d->manager;

    $thrown = false;

    try {
        for ($i = 0; $i < 20; $i++) {
            $m->put("k{$i}", str_repeat('x', 300_000));
        }
    } catch (MemoryFullException) {
        $thrown = true;
    }

    expect($thrown)->toBeTrue();
    expect(fn () => $m->put('huge', str_repeat('x', 500_000)))->toThrow(MemoryFullException::class);
    expect($m->ping())->toBeTrue();

    ($d->stop)();
});

test('MemoryStore: контракт Cache, изоляция префиксов, атомарный increment', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $a = new MemoryStore($d->manager, 'app-a');
    $b = new MemoryStore($d->manager, 'app-b');

    expect($a->put('k', ['x' => 1], 60))->toBeTrue();
    expect($a->get('k'))->toBe(['x' => 1]);
    expect($b->get('k'))->toBeNull();

    expect($a->add('once', 1))->toBeTrue();
    expect($a->add('once', 2))->toBeFalse();
    expect($a->increment('n'))->toBe(1);
    expect($a->increment('n', 4))->toBe(5);
    expect($a->decrement('n'))->toBe(4);
    expect($a->many(['k', 'nope']))->toBe(['k' => ['x' => 1], 'nope' => null]);
    expect($a->remember('r', 60, fn () => 'v'))->toBe('v');

    $b->put('k', 'b');
    expect($a->flush())->toBeTrue();
    expect($a->get('k'))->toBeNull();
    expect($b->get('k'))->toBe('b');

    expect($a->forget('missing'))->toBeTrue();
    ($d->stop)();
});

test('Prune: просроченные ключи выметаются и по команде, и демоном по таймеру', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['cleanup' => ['sweep_interval' => 1]]);
    $d->manager->put('t', 'v', 1);
    sleep(3);

    expect($d->manager->stats()['table']['entries'])->toBe(0);
    expect($d->manager->prune())->toBe(0);

    ($d->stop)();
});

test('pipeline: пакет записей одним кругом, результаты по порядку, 1000 команд подряд', function () {
    if (memory_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $m = $d->manager;

    $results = $m->pipeline(function ($p) {
        $p->put('a', 1)->put('b', ['x' => 1], 60)->add('a', 2)->increment('hits')->increment('hits', 4)
            ->delete('b', 'нет')->put('gone', 'x', -1)->expire('a', 100);
    });

    expect($results)->toBe([true, true, false, 1, 5, 1, true, true]);
    expect($m->get('a'))->toBe(1);
    expect($m->get('hits'))->toBe(5);
    expect($m->has('b'))->toBeFalse();
    expect($m->ttl('a'))->toBeGreaterThan(90);

    $big = $m->pipeline(function ($p) {
        for ($i = 0; $i < 1000; $i++) {
            $p->put("p{$i}", str_repeat('z', 300));
        }
    });

    expect($big)->toHaveCount(1000);
    expect(count($m->keys('p')))->toBe(1000);
    expect($m->pipeline(fn () => null))->toBe([]);

    $m->put('text', 'abc');
    $threw = false;

    try {
        $m->pipeline(fn ($p) => $p->put('ok', 1)->increment('text'));
    } catch (Throwable) {
        $threw = true;
    }

    expect($m->get('ok'))->toBe(1);

    ($d->stop)();
});
