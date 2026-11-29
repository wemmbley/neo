<?php

declare(strict_types=1);

use Neo\Network\UDP\Server\Monitor\Daemon\Aggregator;
use Neo\Network\UDP\Server\Monitor\Wire\Wire;

function reqPacket(string $route, int $status, int $latencyUs, int $dbUs = 0, int $poolUs = 0, int $cpuUs = 0, int $queries = 0, array $q = [], int $flags = 0, int $pid = 10): array
{
    return Wire::decode(Wire::encodeRequest(Wire::TYPE_REQ, $pid, $status, $flags, $queries, $latencyUs, $latencyUs, $dbUs, $poolUs, 0, 0, $cpuUs, $route, $q));
}

it('считает RPS, QPS и ошибки за секунду', function () {
    $agg = new Aggregator();
    $now = microtime(true);

    for ($i = 0; $i < 10; $i++) {
        $agg->ingest(reqPacket('GET /a', $i === 0 ? 500 : 200, 2_000, 500, 0, 1_500, 2), $now);
    }

    $point = $agg->closeSecond(1000);

    expect($point['rps'])->toBe(10);
    expect($point['qps'])->toBe(20);
    expect($point['err'])->toBe(1);
    expect($point['p50'])->toBeGreaterThan(1.0)->toBeLessThan(2.1);
    expect($agg->counters()['requests'])->toBe(10);
});

it('считает маршруты в таблице и даёт подсказки о причинах', function () {
    $agg = new Aggregator();
    $now = microtime(true);

    for ($i = 0; $i < 30; $i++) {
        $agg->ingest(reqPacket('GET /pool', 200, 100_000, 20_000, 60_000, 5_000, 2), $now);      // ждёт пул
        $agg->ingest(reqPacket('GET /nplus', 200, 50_000, 40_000, 0, 4_000, 25), $now);          // много SQL
        $agg->ingest(reqPacket('GET /cpu', 200, 50_000, 0, 0, 45_000, 0), $now);                  // CPU
        $agg->ingest(reqPacket('GET /sleep', 200, 450_000, 0, 0, 1_000, 0), $now);                // ожидание
        $agg->ingest(reqPacket('GET /err', 503, 1_000), $now);                                     // ошибки
    }

    $agg->closeSecond(1000);

    $rows = array_column($agg->routeTable(), null, 'route');

    expect($rows['GET /pool']['hints'])->toContain('pool');
    expect($rows['GET /nplus']['hints'])->toContain('n+1');
    expect($rows['GET /nplus']['hints'])->toContain('db');
    expect($rows['GET /cpu']['hints'])->toContain('cpu');
    expect($rows['GET /sleep']['hints'])->toContain('wait');
    expect($rows['GET /err']['hints'])->toContain('errors');
    expect($rows['GET /pool']['pool'])->toBe(60.0);
    expect($rows['GET /nplus']['qpr'])->toBe(25.0);
});

it('агрегирует BATCH от воркера и запоминает его состояние', function () {
    $agg = new Aggregator();
    $hist = array_fill(0, Wire::BUCKETS, 0);
    $hist[4] = 40;
    $route = ['count' => 40, 's2' => 40, 's3' => 0, 's4' => 0, 's5' => 0, 'lat' => 120_000, 'lat_max' => 5_000, 'busy' => 125_000, 'db_n' => 80, 'db' => 60_000, 'pool' => 2_000, 'view' => 0, 'http' => 0, 'cpu' => 0, 'hist' => $hist];

    foreach (Wire::encodeBatch(55, 1000, ['lag_us' => 2_500, 'coroutines' => 9, 'mem' => 30_000_000, 'pool' => [4, 1, 3, 8, 0], 'kind' => 0], ['GET /b' => $route], []) as $packet) {
        $agg->ingest(Wire::decode($packet), microtime(true));
    }

    $point = $agg->closeSecond(2000);
    $worker = $agg->workers(microtime(true))[0];

    expect($point['rps'])->toBe(40);
    expect($point['qps'])->toBe(80);
    expect($worker['pid'])->toBe(55);
    expect($worker['kind'])->toBe('swoole');
    expect($worker['lag_us'])->toBe(2_500);
    expect($worker['coroutines'])->toBe(9);
    expect($worker['pool']['leased'])->toBe(3);
});

it('копит SQL по хешу, подставляет текст и сортирует по суммарному времени', function () {
    $agg = new Aggregator();
    $fast = 'select 1';
    $slow = 'select * from big';

    $agg->ingest(reqPacket('GET /a', 200, 5_000, 4_000, 0, 0, 2, [crc32($fast) => [1, 100, 100, $fast], crc32($slow) => [1, 3_900, 3_900, $slow]]), microtime(true));
    $agg->ingest(reqPacket('GET /a', 200, 5_000, 4_000, 0, 0, 2, [crc32($slow) => [1, 3_900, 3_900, null]]), microtime(true));

    $top = $agg->topSql();

    expect($top[0]['sql'])->toBe($slow);
    expect($top[0]['count'])->toBe(2);
    expect($top[0]['total_ms'])->toBe(7.8);
});

it('ведёт список медленных запросов и сбрасывается по reset()', function () {
    $agg = new Aggregator();
    $agg->ingest(reqPacket('GET /slow', 200, 900_000, 800_000, 0, 0, 1, [1 => [1, 800_000, 800_000, 'select slow']], Wire::FLAG_SLOW), microtime(true));

    $slow = $agg->slow();

    expect($slow)->toHaveCount(1);
    expect($slow[0]['route'])->toBe('GET /slow');
    expect($slow[0]['sql'][0]['sql'])->toBe('select slow');

    $agg->reset();

    expect($agg->slow())->toBe([]);
    expect($agg->topSql())->toBe([]);
});

it('ограничивает число маршрутов и игнорирует мусорные пакеты', function () {
    $agg = new Aggregator();
    $now = microtime(true);

    for ($i = 0; $i < 700; $i++) {
        $agg->ingest(reqPacket("GET /r/$i", 200, 1_000), $now);
    }

    $agg->ingest(null, $now);
    $agg->closeSecond(1000);

    expect(count($agg->routeTable()))->toBeLessThan(502);
    expect($agg->counters()['dropped'])->toBe(1);
});
