<?php

declare(strict_types=1);

use Neo\Network\UDP\Server\Monitor\Wire\Wire;

function wireRoute(int $count = 1): array
{
    $hist = array_fill(0, Wire::BUCKETS, 0);
    $hist[3] = $count;

    return [
        'count' => $count, 's2' => $count, 's3' => 0, 's4' => 0, 's5' => 0,
        'lat' => 3000 * $count, 'lat_max' => 3500, 'busy' => 3200 * $count,
        'db_n' => 2 * $count, 'db' => 900 * $count, 'pool' => 0, 'view' => 0, 'http' => 0, 'cpu' => 0,
        'hist' => $hist,
    ];
}

it('кодирует и декодирует пакет REQ без потерь', function () {
    $sql = 'select * from users where id = ?';
    $packet = Wire::encodeRequest(Wire::TYPE_REQ, 4242, 200, Wire::FLAG_SLOW, 3, 12_345, 15_000, 4_000, 100, 7, 9, 8_000, 'GET /api/users/{id}', [
        crc32($sql) => [2, 3_000, 2_000, $sql],
        77 => [1, 1_000, 1_000, null],
    ]);

    $m = Wire::decode($packet);

    expect($m['type'])->toBe(Wire::TYPE_REQ);
    expect($m['pid'])->toBe(4242);
    expect($m['status'])->toBe(200);
    expect($m['flags'])->toBe(Wire::FLAG_SLOW);
    expect($m['queries_total'])->toBe(3);
    expect($m['latency_us'])->toBe(12_345);
    expect($m['busy_us'])->toBe(15_000);
    expect($m['db_us'])->toBe(4_000);
    expect($m['pool_us'])->toBe(100);
    expect($m['cpu_us'])->toBe(8_000);
    expect($m['route'])->toBe('GET /api/users/{id}');
    expect($m['queries'][crc32($sql)])->toBe([2, 3_000, 2_000, $sql]);
    expect($m['queries'][77])->toBe([1, 1_000, 1_000, null]);
});

it('режет большие BATCH на несколько пакетов и не теряет маршруты', function () {
    $routes = [];

    for ($i = 0; $i < 600; $i++) {
        $routes["GET /r/$i/{id}"] = wireRoute();
    }

    $packets = Wire::encodeBatch(99, 1000, ['lag_us' => 1500, 'coroutines' => 12, 'mem' => 50_000_000, 'pool' => [4, 3, 1, 8, 0], 'kind' => 0], $routes, [5 => [3, 900, 400, 'select x']]);

    expect(count($packets))->toBeGreaterThan(1);

    $total = 0;

    foreach ($packets as $packet) {
        expect(strlen($packet))->toBeLessThan(Wire::MAX_PACKET + 1);
        $total += count(Wire::decode($packet)['routes']);
    }

    $first = Wire::decode($packets[0]);

    expect($total)->toBe(600);
    expect($first['lag_us'])->toBe(1500);
    expect($first['pool'])->toBe(['total' => 4, 'idle' => 3, 'leased' => 1, 'max' => 8, 'waiters' => 0]);
    expect($first['queries'][5])->toBe([3, 900, 400, 'select x']);
});

it('декодер возвращает null на мусоре, чужой версии и обрезанных пакетах', function () {
    $good = Wire::encodeRequest(Wire::TYPE_REQ, 1, 200, 0, 0, 1, 1, 0, 0, 0, 0, 0, 'GET /', []);

    expect(Wire::decode('garbage'))->toBeNull();
    expect(Wire::decode(''))->toBeNull();
    expect(Wire::decode(substr($good, 0, 20)))->toBeNull();
    expect(Wire::decode(substr_replace($good, "\x09", 2, 1)))->toBeNull();
    expect(Wire::decode(substr_replace($good, "\x09", 3, 1)))->toBeNull();
    expect(Wire::decode(random_bytes(200)))->toBeNull();
});

it('раскладывает задержки по корзинам и оценивает квантили', function () {
    expect(Wire::bucket(100))->toBe(0);
    expect(Wire::bucket(250))->toBe(1);
    expect(Wire::bucket(999))->toBe(2);
    expect(Wire::bucket(10_000_000))->toBe(Wire::BUCKETS - 1);

    $hist = array_fill(0, Wire::BUCKETS, 0);
    $hist[3] = 5; // 1..2 мс
    $hist[5] = 2; // 4..8 мс

    expect(Wire::quantile($hist, 0.5, 9_000))->toBeGreaterThan(1.0)->toBeLessThan(2.0);
    expect(Wire::quantile($hist, 0.99, 6_000))->toBeLessThan(6.01);
    expect(Wire::quantile(array_fill(0, Wire::BUCKETS, 0), 0.5, 0))->toBe(0.0);
});
