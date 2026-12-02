<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\MemoryManager;

/**
 * Клиент поверх нескольких демонов.
 *
 * @param list<object> $daemons
 */
function cluster_manager(array $daemons, array $extra = []): MemoryManager
{
    $nodes = array_map(static fn (object $d): array => ['transport' => 'unix', 'path' => $d->config['transports']['unix']['path']], $daemons);

    return new MemoryManager(new MemorySettings(array_replace_recursive([
        'nodes' => $nodes,
        'snapshot' => ['enabled' => false],
    ], $extra), memory_tmp_dir()));
}

function cluster_stop(array $daemons): void
{
    foreach ($daemons as $d) {
        ($d->stop)();
    }
}

test('кластер: ключи делятся между узлами, чтение и запись видят одно и то же', function () {
    if (!memory_can_spawn()) {
        expect(true)->toBeTrue();

        return;
    }

    $daemons = [memory_daemon(['snapshot' => ['enabled' => false]]), memory_daemon(['snapshot' => ['enabled' => false]]), memory_daemon(['snapshot' => ['enabled' => false]])];
    $m = cluster_manager($daemons);

    expect($m->isCluster())->toBeTrue();
    expect($m->ping())->toBeTrue();

    $values = [];

    for ($i = 0; $i < 300; $i++) {
        $values["key:{$i}"] = "значение {$i}";
    }

    expect($m->putMany($values))->toBeTrue();

    $perNode = array_map(static fn (object $d): int => $d->manager->stats()['table']['count'] ?? count($d->manager->keys('key:')), $daemons);
    expect(array_sum($perNode))->toBe(300);

    foreach ($perNode as $count) {
        expect($count)->toBeGreaterThan(40);
    }

    expect($m->get('key:7'))->toBe('значение 7');
    expect($m->many(['key:1', 'key:2', 'нет', 'key:299']))->toBe(['key:1' => 'значение 1', 'key:2' => 'значение 2', 'key:299' => 'значение 299']);
    expect($m->has('key:5'))->toBeTrue();
    expect(count($m->keys('key:')))->toBe(300);
    expect($m->increment('counter', 5))->toBe(5);
    expect($m->increment('counter'))->toBe(6);
    expect($m->delete('key:1', 'key:2', 'key:3', 'нет'))->toBe(3);
    expect($m->flushPrefix('key:'))->toBe(297);
    expect($m->keys('key:'))->toBe([]);

    $stats = $m->stats();
    expect($stats['cluster'])->toBeTrue();
    expect($stats['nodes'])->toHaveCount(3);

    cluster_stop($daemons);
});

test('кластер: теги держат связанные ключи на одном узле, структуры и множественные операции работают', function () {
    if (!memory_can_spawn()) {
        expect(true)->toBeTrue();

        return;
    }

    $daemons = [memory_daemon(['snapshot' => ['enabled' => false]]), memory_daemon(['snapshot' => ['enabled' => false]])];
    $m = cluster_manager($daemons);

    $m->sadd('{room:1}:online', 'a', 'b', 'c');
    $m->sadd('{room:1}:admins', 'b');
    expect($m->sinter('{room:1}:online', '{room:1}:admins'))->toBe(['b']);
    expect($m->sinterstore('{room:1}:both', '{room:1}:online', '{room:1}:admins'))->toBe(1);

    # Ключи без общего тега, скорее всего, на разных узлах: операция над ними отвергается, а не врёт.
    $threw = 0;

    for ($i = 0; $i < 30; $i++) {
        $m->sadd("a{$i}", 'x');
        $m->sadd("b{$i}", 'x');

        try {
            $m->sinter("a{$i}", "b{$i}");
        } catch (MemoryException) {
            $threw++;
        }
    }

    expect($threw)->toBeGreaterThan(0);

    $m->zadd('top', ['a' => 3, 'b' => 9]);
    expect($m->zrevrange('top', 0, 0))->toBe(['b']);

    $results = $m->pipeline(function ($p) {
        for ($i = 0; $i < 50; $i++) {
            $p->put("p{$i}", $i)->increment('hits')->hset("h{$i}", 'n', $i);
        }
    });

    expect($results)->toHaveCount(150);
    expect($m->get('hits'))->toBe(50);
    expect($m->get('p17'))->toBe(17);
    expect($m->hget('h33', 'n'))->toBe(33);
    expect($results[1])->toBe(1);
    expect($results[148])->toBe(50);

    cluster_stop($daemons);
});

test('кластер: упавший узел не ломает ключи остальных, нода возвращается без потери вида', function () {
    if (!memory_can_spawn()) {
        expect(true)->toBeTrue();

        return;
    }

    $daemons = [memory_daemon(['snapshot' => ['enabled' => false]]), memory_daemon(['snapshot' => ['enabled' => false]])];
    $m = cluster_manager($daemons);

    for ($i = 0; $i < 60; $i++) {
        $m->put("k{$i}", $i);
    }

    ($daemons[1]->kill)();

    $ok = 0;
    $down = 0;

    for ($i = 0; $i < 60; $i++) {
        try {
            $ok += $m->get("k{$i}") === $i ? 1 : 0;
        } catch (MemoryConnectionException) {
            $down++;
        }
    }

    expect($ok)->toBeGreaterThan(10);
    expect($down)->toBeGreaterThan(10);
    expect($ok + $down)->toBe(60);
    expect($m->ping())->toBeFalse();

    $stats = $m->stats();
    expect(array_filter($stats['nodes'], static fn (array $n): bool => isset($n['error'])))->toHaveCount(1);

    cluster_stop($daemons);
});

test('настройка nodes: строки host:port, веса, один узел остаётся обычным режимом', function () {
    $s = new MemorySettings(['nodes' => '10.0.0.1:9510, 10.0.0.2:9511', 'transports' => ['tcp' => ['token' => 'T']]], sys_get_temp_dir());
    $nodes = $s->nodes();

    expect($nodes)->toHaveCount(2);
    expect($nodes[0][0]->describe())->toBe('tcp://10.0.0.1:9510');
    expect($nodes[1][0]->describe())->toBe('tcp://10.0.0.2:9511');
    expect($nodes[1][0]->token())->toBe('T');

    $weighted = new MemorySettings(['nodes' => [['host' => 'a', 'port' => 1, 'weight' => 3], ['host' => 'b', 'port' => 2]]], sys_get_temp_dir());
    expect($weighted->nodes()[0][1])->toBe(3);

    $single = new MemoryManager(new MemorySettings(['transport' => 'unix'], sys_get_temp_dir()));
    expect($single->isCluster())->toBeFalse();
    expect(count($single->nodes()))->toBe(1);
});

test('консистентное хеширование: ключ с тегом всегда на узле тега, добавление узла двигает малую долю', function () {
    $two = new MemoryManager(new MemorySettings(['nodes' => ['h1:1', 'h2:1']], sys_get_temp_dir()));
    $three = new MemoryManager(new MemorySettings(['nodes' => ['h1:1', 'h2:1', 'h3:1']], sys_get_temp_dir()));

    expect($two->nodeFor('{u:5}:a'))->toBe($two->nodeFor('{u:5}:b'));

    $moved = 0;
    $total = 2000;

    for ($i = 0; $i < $total; $i++) {
        $before = $two->nodeFor("k{$i}")->describe();
        $after = $three->nodeFor("k{$i}")->describe();
        $moved += $before !== $after ? 1 : 0;
    }

    # Идеал: 1/3 ключей уходят на новый узел; остальные остаются на месте.
    expect($moved)->toBeLessThan((int) ($total * 0.5));
    expect($moved)->toBeGreaterThan((int) ($total * 0.2));
});

test('TLS: канал шифруется, токен проверяется, открытый клиент отвергается', function () {
    if (!memory_can_spawn() || !function_exists('openssl_pkey_new') || trim((string) @shell_exec('command -v openssl')) === '') {
        expect(true)->toBeTrue();

        return;
    }

    $dir = memory_tmp_dir();
    $cmd = 'openssl req -x509 -newkey rsa:2048 -nodes -keyout ' . escapeshellarg($dir . '/k.pem') . ' -out ' . escapeshellarg($dir . '/c.pem')
        . ' -days 2 -subj /CN=localhost -addext subjectAltName=DNS:localhost,IP:127.0.0.1 2>/dev/null';
    @shell_exec($cmd);

    if (!is_file($dir . '/c.pem')) {
        expect(true)->toBeTrue();

        return;
    }

    $tls = ['enabled' => true, 'cert' => $dir . '/c.pem', 'key' => $dir . '/k.pem', 'cafile' => $dir . '/c.pem', 'peer_name' => 'localhost'];
    $port = random_int(20000, 45000);
    $tcp = ['host' => '127.0.0.1', 'port' => $port, 'token' => 'секрет', 'tls' => $tls];
    $d = memory_daemon(['transport' => 'tcp', 'transports' => ['tcp' => $tcp], 'snapshot' => ['enabled' => false]]);
    $m = $d->manager;

    expect($m->transport()->describe())->toStartWith('tls://');
    expect($m->put('big', str_repeat('Ж', 150_000)))->toBeTrue();
    expect(strlen($m->get('big')))->toBe(300_000);
    expect($m->zadd('z', 'a', 1))->toBe(1);

    $wrongToken = new MemoryManager(new MemorySettings(['transport' => 'tcp', 'transports' => ['tcp' => ['token' => 'не тот'] + $tcp]], $dir));
    expect(fn () => $wrongToken->get('big'))->toThrow(MemoryConnectionException::class);

    $plain = new MemoryManager(new MemorySettings(['transport' => 'tcp', 'transports' => ['tcp' => ['tls' => ['enabled' => false]] + $tcp]], $dir));
    expect($plain->ping())->toBeFalse();

    # Сертификат не от доверенного CA: клиент с проверкой отказывается.
    $strict = new MemoryManager(new MemorySettings(['transport' => 'tcp', 'transports' => ['tcp' => ['tls' => ['enabled' => true, 'verify' => true, 'cafile' => '/нет/такого.pem']] + $tcp]], $dir));
    expect($strict->ping())->toBeFalse();

    ($d->stop)();
});
