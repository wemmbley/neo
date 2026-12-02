<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Memory\Engine\Structures;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\MemoryManager;
use Neo\Information\Memory\Server\Snapshot;

function structures_skip(): bool
{
    return !memory_can_spawn();
}

test('хеш: поля, перезапись, hincrby, удаление; пустой хеш исчезает', function () {
    $s = new Structures();

    expect($s->hset('h', ['a', 'i1', 'b', 'i2']))->toBe(2);
    expect($s->hset('h', ['a', 'i9']))->toBe(0);
    expect($s->hset('h', ['a', 'zzz'], true))->toBe(0);
    expect($s->hget('h', 'a'))->toBe('i9');
    expect($s->hlen('h'))->toBe(2);
    expect($s->hincrby('h', 'a', 'i5'))->toBe('i14');
    expect($s->hincrby('h', 'new', 'i1'))->toBe('i1');
    expect($s->hincrby('h', 'b', 'sтекст'))->toBeNull();
    expect($s->hdel('h', ['a', 'b', 'нет']))->toBe(2);
    expect($s->hdel('h', ['new']))->toBe(1);
    expect($s->has('h'))->toBeFalse();
});

test('множества: add/rem, пересечение, объединение, разность, pop', function () {
    $s = new Structures();
    $s->sadd('a', ['1', '2', '3', 'x']);
    $s->sadd('b', ['2', '3', '4']);

    expect($s->sadd('a', ['3', '9']))->toBe(1);
    expect($s->setop('inter', ['a', 'b']))->toBe(['2', '3']);
    expect($s->setop('union', ['a', 'b']))->toHaveCount(6);
    expect($s->setop('diff', ['a', 'b']))->toBe(['1', 'x', '9']);
    expect($s->sismember('a', 'x'))->toBeTrue();
    expect($s->srem('a', ['x', 'нет']))->toBe(1);
    expect($s->sreplace('c', $s->setop('inter', ['a', 'b'])))->toBe(2);

    $popped = $s->spop('b', 2);
    expect($popped)->toHaveCount(2);
    expect($s->scard('b'))->toBe(1);
});

test('sorted set: счета, ранги, диапазоны, границы, pop, агрегаты', function () {
    $s = new Structures();
    $s->zadd('z', ['10', 'a', '20', 'b', '20', 'c', '5', 'd']);

    expect($s->zrange('z', 0, -1))->toBe([['d', 5.0], ['a', 10.0], ['b', 20.0], ['c', 20.0]]);
    expect($s->zrange('z', 0, 1, true))->toBe([['c', 20.0], ['b', 20.0]]);
    expect($s->zrank('z', 'b'))->toBe(2);
    expect($s->zrank('z', 'b', true))->toBe(1);
    expect($s->zrank('z', 'нет'))->toBeNull();
    expect($s->zcount('z', '(5', '20'))->toBe(3);
    expect($s->zcount('z', '-inf', '+inf'))->toBe(4);
    expect($s->zrangebyscore('z', '10', '20', true, 1, 2))->toBe([['b', 20.0], ['a', 10.0]]);
    expect($s->zincrby('z', 'd', '100'))->toBe(105.0);
    expect($s->zpop('z', 1, true))->toBe([['d', 105.0]]);
    expect($s->zpop('z', 1, false))->toBe([['a', 10.0]]);
    expect($s->zremrangebyscore('z', '20', '20'))->toBe(2);
    expect($s->has('z'))->toBeFalse();

    $s->zadd('z', ['1', 'x', '2', 'y']);
    expect($s->aggregate('z', 'sum')['value'])->toBe(3.0);
    expect($s->aggregate('z', 'max')['value'])->toBe(2.0);
    expect($s->aggregate('z', 'avg')['value'])->toBe(1.5);

    $s->hset('h', ['a', 'i4', 'b', 'd2.5', 'c', 'sтекст']);
    expect($s->aggregate('h', 'sum'))->toBe(['value' => 6.5, 'count' => 2]);
});

test('zunionstore/zinterstore: веса и агрегаты', function () {
    $s = new Structures();
    $s->zadd('a', ['1', 'x', '2', 'y']);
    $s->zadd('b', ['10', 'y', '20', 'z']);

    expect($s->zstore('u', ['a', 'b'], [1.0, 2.0], 'sum', false))->toBe(3);
    expect($s->zrange('u', 0, -1))->toBe([['x', 1.0], ['y', 22.0], ['z', 40.0]]);
    expect($s->zstore('i', ['a', 'b'], [], 'max', true))->toBe(1);
    expect($s->zrange('i', 0, -1))->toBe([['y', 10.0]]);
});

test('структуры: тип, срок жизни, префиксы, ошибки типов', function () {
    $now = new stdClass();
    $now->t = 1000;
    $s = new Structures(clock: static fn (): int => $now->t);

    $s->sadd('s', ['1']);
    $s->hset('h', ['a', 'i1']);
    $s->expire('s', 1010);

    expect($s->kind('s'))->toBe(Structures::SET);
    expect(fn () => $s->hget('s', 'a'))->toThrow(MemoryException::class);
    expect(fn () => $s->zadd('h', ['1', 'm']))->toThrow(MemoryException::class);
    expect(fn () => $s->zadd('z', ['abc', 'm']))->toThrow(MemoryException::class);
    expect($s->has('z'))->toBeFalse();

    $now->t = 1011;
    expect($s->has('s'))->toBeFalse();
    expect($s->keys())->toBe(['h']);
    expect($s->deletePrefix('h'))->toBe(['h']);
});

test('sorted set сверен с эталонной моделью на случайных операциях', function () {
    mt_srand(11);
    $s = new Structures();
    $model = [];
    $sort = static function (array $m): array {
        $keys = array_map('strval', array_keys($m));
        usort($keys, static fn ($a, $b) => $m[$a] <=> $m[$b] ?: strcmp($a, $b));

        return $keys;
    };
    $bad = 0;

    for ($i = 0; $i < 8000; $i++) {
        $member = 'm' . mt_rand(0, 60);
        $score = mt_rand(-10, 10) / (mt_rand(0, 1) ? 1 : 4);

        switch (mt_rand(0, 5)) {
            case 0:
            case 1:
                $s->zadd('z', [Structures::format($score), $member]);
                $model[$member] = $score;
                break;
            case 2:
                $s->zincrby('z', $member, Structures::format($score));
                $model[$member] = ($model[$member] ?? 0) + $score;
                break;
            case 3:
                $s->zrem('z', [$member]);
                unset($model[$member]);
                break;
            case 4:
                $order = $sort($model);
                $n = count($order);
                $a = mt_rand(-3, $n + 1);
                $b = mt_rand(-3, $n + 1);
                $rev = mt_rand(0, 1) === 1;
                $got = array_map(static fn ($r) => $r[0], $s->zrange('z', $a, $b, $rev));
                $seq = $rev ? array_reverse($order) : $order;
                $aa = $a < 0 ? max(0, $n + $a) : $a;
                $bb = $b < 0 ? $n + $b : min($b, $n - 1);
                $want = ($aa > $bb || $aa >= $n) ? [] : array_slice($seq, $aa, $bb - $aa + 1);
                $bad += $got === $want ? 0 : 1;
                break;
            case 5:
                $bad += $s->zcard('z') === count($model) ? 0 : 1;
                break;
        }
    }

    expect($bad)->toBe(0);
});

test('демон: хеши, множества, sorted set и подсчёты через клиент', function () {
    if (structures_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $m = $d->manager;

    expect($m->hset('user:1', ['name' => 'Иван', 'tags' => ['a', 'b'], 'visits' => 0]))->toBe(3);
    expect($m->hincrby('user:1', 'visits', 5))->toBe(5);
    expect($m->hincrby('user:1', 'balance', 2.5))->toBe(2.5);
    expect($m->hincrby('user:1', 'name'))->toBeFalse();
    expect($m->hget('user:1', 'tags'))->toBe(['a', 'b']);
    expect($m->hget('user:1', 'нет', 'пусто'))->toBe('пусто');
    expect($m->hgetall('user:1')['name'])->toBe('Иван');
    expect($m->hmget('user:1', ['name', 'нет']))->toBe(['name' => 'Иван']);
    expect($m->hexists('user:1', 'visits'))->toBeTrue();
    expect($m->hsetnx('user:1', 'name', 'Другой'))->toBeFalse();
    expect($m->aggregate('user:1', 'sum'))->toBe(7.5);

    $m->sadd('online', 'a', 'b', 'c');
    $m->sadd('admins', 'b', 'z');
    expect($m->sinter('online', 'admins'))->toBe(['b']);
    expect($m->sunionstore('all', 'online', 'admins'))->toBe(4);
    expect($m->scard('all'))->toBe(4);
    expect($m->sismember('online', 'a'))->toBeTrue();

    $m->zadd('top', ['Иван' => 150, 'Анна' => 90, 'Пётр' => 120]);
    expect($m->zincrby('top', 'Анна', 70))->toBe(160.0);
    expect($m->zrevrange('top', 0, 1, true))->toBe(['Анна' => 160.0, 'Иван' => 150.0]);
    expect($m->zrevrank('top', 'Пётр'))->toBe(2);
    expect($m->zcount('top', 100, '+inf'))->toBe(3);
    expect($m->zrangebyscore('top', '(120', 160))->toBe(['Иван', 'Анна']);
    expect($m->aggregate('top', 'max'))->toBe(160.0);
    expect($m->zpopmin('top'))->toBe(['Пётр' => 120.0]);
    expect($m->type('top'))->toBe('zset');
    expect($m->type('online'))->toBe('set');
    expect($m->type('user:1'))->toBe('hash');

    $m->put('str', 1);
    expect($m->type('str'))->toBe('string');
    expect($m->type('нет'))->toBe('none');

    ($d->stop)();
});

test('демон: структуры делят имена с обычными ключами, срок жизни, удаление и поиск по префиксу', function () {
    if (structures_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $m = $d->manager;

    $m->hset('p:h', 'a', 1);
    $m->put('p:s', 'x');

    expect(fn () => $m->put('p:h', 'oops'))->toThrow(MemoryException::class);
    expect(fn () => $m->sadd('p:s', 'm'))->toThrow(MemoryException::class);
    expect(fn () => $m->increment('p:h'))->toThrow(MemoryException::class);

    expect($m->has('p:h'))->toBeTrue();
    expect($m->keys('p:'))->toHaveCount(2);
    expect($m->expire('p:h', 100))->toBeTrue();
    expect($m->ttl('p:h'))->toBeGreaterThan(90);
    expect($m->delete('p:h', 'p:s'))->toBe(2);
    expect($m->has('p:h'))->toBeFalse();

    $m->zadd('r:z', 'a', 1);
    $m->sadd('r:s', 'a');
    expect($m->flushPrefix('r:'))->toBe(2);
    expect($m->keys('r:'))->toBe([]);

    $m->sadd('t', 'a');
    $m->expire('t', 1);
    sleep(2);
    expect($m->scard('t'))->toBe(0);

    ($d->stop)();
});

test('демон: структуры переживают падение через sqlite-снимок', function () {
    if (structures_skip() || !extension_loaded('pdo_sqlite')) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon(['snapshot' => ['enabled' => true, 'interval' => 1]]);
    $m = $d->manager;

    $m->hset('user', ['name' => 'Иван', 'visits' => 3]);
    $m->zadd('top', ['a' => 1, 'b' => 2]);
    $m->sadd('s', 'x', 'y');
    $m->hset('gone', 'a', 1);
    $m->delete('gone');
    sleep(2);

    ($d->kill)();
    ($d->start)();

    expect($m->hget('user', 'name'))->toBe('Иван');
    expect($m->hincrby('user', 'visits'))->toBe(4);
    expect($m->zrevrange('top', 0, -1))->toBe(['b', 'a']);
    expect($m->zrank('top', 'a'))->toBe(0);
    expect($m->smembers('s'))->toHaveCount(2);
    expect($m->has('gone'))->toBeFalse();

    ($d->stop)();
});

test('Snapshot: структуры пишутся целиком, чистка удаляет просроченные и забытые', function () {
    if (!extension_loaded('pdo_sqlite')) {
        expect(true)->toBeTrue();

        return;
    }

    $dir = memory_tmp_dir();
    $snapshot = new Snapshot($dir . '/s.sqlite');
    $s = new Structures(clock: static fn (): int => 1000);
    $s->zadd('z', ['1', 'a']);
    $s->hset('h', ['f', 'i1']);
    $s->sadd('old', ['x']);

    expect($snapshot->writeStructures($s, $s->takeDirty(), 1000))->toBe(3);

    $restored = new Structures();
    expect($snapshot->restoreStructures($restored, 1001))->toBe(3);
    expect($restored->zrange('z', 0, -1))->toBe([['a', 1.0]]);
    expect($restored->hget('h', 'f'))->toBe('i1');

    $s->delete('old');
    $s->expire('h', 1500);
    $snapshot->writeStructures($s, $s->takeDirty(), 1002);
    expect($snapshot->restoreStructures(new Structures(), 1003))->toBe(2);

    expect($snapshot->cleanupStructures($s, 7, 1600))->toBe(1);
    expect($snapshot->restoreStructures(new Structures(), 1600))->toBe(1);
});

test('pipeline: структуры одним кругом, результаты по порядку', function () {
    if (structures_skip()) {
        expect(true)->toBeTrue();

        return;
    }

    $d = memory_daemon();
    $m = $d->manager;

    $r = $m->pipeline(fn ($p) => $p->hset('h', 'a', 1)->hincrby('h', 'a', 2)->sadd('q', 'x', 'y')->zadd('z', 'm', 5)->zincrby('z', 'm', 1.5)->srem('q', 'x'));

    expect($r)->toBe([1, 3, 2, 1, 6.5, 1]);
    expect($m->hget('h', 'a'))->toBe(3);
    expect($m->zscore('z', 'm'))->toBe(6.5);

    ($d->stop)();
});
