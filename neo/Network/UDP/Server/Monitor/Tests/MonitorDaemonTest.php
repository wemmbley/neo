<?php

declare(strict_types=1);

use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\UDP\Server\Monitor\Daemon\MetricStore;
use Neo\Network\UDP\Server\Monitor\Daemon\MonitorDaemon;
use Neo\Network\UDP\Server\Monitor\System\NullProbe;
use Neo\Network\UDP\Server\Monitor\Wire\Wire;

function daemonFor(StreamLoop $loop, string $token = '', ?MetricStore $store = null, string $httpHost = '127.0.0.1'): MonitorDaemon
{
    $daemon = new MonitorDaemon($loop, [
        'udp_host' => '127.0.0.1', 'udp_port' => 0, 'http_host' => $httpHost, 'http_port' => 0, 'token' => $token, 'flush_seconds' => 1,
    ], new NullProbe(), $store);
    $daemon->start();

    return $daemon;
}

function sendUdp(int $port, string $packet): void
{
    $s = stream_socket_client("udp://127.0.0.1:$port");
    fwrite($s, $packet);
    fclose($s);
}

function pump(StreamLoop $loop, float $seconds = 0.1): void
{
    $until = microtime(true) + $seconds;

    while (microtime(true) < $until) {
        $loop->tick();
    }
}

function httpGet(StreamLoop $loop, int $port, string $path, array $headers = [], string $method = 'GET'): string
{
    $client = stream_socket_client("tcp://127.0.0.1:$port");
    $extra = '';

    foreach ($headers as $k => $v) {
        $extra .= "$k: $v\r\n";
    }

    fwrite($client, "$method $path HTTP/1.1\r\nHost: 127.0.0.1\r\n{$extra}Connection: close\r\n\r\n");
    stream_set_blocking($client, false);

    $out = '';
    $until = microtime(true) + 0.4;

    while (microtime(true) < $until && !feof($client)) {
        $loop->tick();
        $chunk = fread($client, 65536);
        $out .= is_string($chunk) ? $chunk : '';
    }

    fclose($client);

    return $out;
}

it('демон принимает UDP, считает метрики и отдаёт их по /api/snapshot', function () {
    $loop = new StreamLoop();
    $daemon = daemonFor($loop);

    sendUdp($daemon->udpPort(), Wire::encodeRequest(Wire::TYPE_REQ, 77, 200, 0, 1, 4_000, 4_500, 1_000, 0, 0, 0, 2_000, 'GET /x', [5 => [1, 1_000, 1_000, 'select 1']]));
    sendUdp($daemon->udpPort(), 'мусор');
    pump($loop);
    $daemon->tick();

    $snapshot = $daemon->snapshot();

    expect($snapshot['counters']['requests'])->toBe(1);
    expect($snapshot['counters']['dropped'])->toBe(1);
    expect($snapshot['point']['rps'])->toBe(1);
    expect($snapshot['routes'][0]['route'])->toBe('GET /x');
    expect($snapshot['sql'][0]['sql'])->toBe('select 1');
    expect($snapshot['mode'])->toBe('sync');

    $json = httpGet($loop, $daemon->httpPort(), '/api/snapshot');
    expect($json)->toContain('200 OK');
    expect($json)->toContain('"route":"GET /x"');

    $daemon->stop();
});

it('SSE: клиент получает init и затем tick каждую секунду', function () {
    $loop = new StreamLoop();
    $daemon = daemonFor($loop);

    $client = stream_socket_client('tcp://127.0.0.1:' . $daemon->httpPort());
    fwrite($client, "GET /events HTTP/1.1\r\nHost: 127.0.0.1\r\n\r\n");
    stream_set_blocking($client, false);

    pump($loop, 0.15);
    $daemon->tick();
    pump($loop, 0.05);

    $received = (string) fread($client, 1_000_000);

    expect($received)->toContain('Content-Type: text/event-stream');
    expect($received)->toContain('event: init');
    expect($received)->toContain('event: tick');
    expect($received)->toContain('Transfer-Encoding: chunked');

    fclose($client);
    pump($loop, 0.1);
    $daemon->stop();
});

it('токен: без него 401, с Bearer, ?token и cookie пускает, ссылка с ?token ставит cookie', function () {
    $loop = new StreamLoop();
    $daemon = daemonFor($loop, 's3cret');
    $port = $daemon->httpPort();

    expect(httpGet($loop, $port, '/api/snapshot'))->toContain('401');
    expect(httpGet($loop, $port, '/api/snapshot', ['Authorization' => 'Bearer wrong']))->toContain('401');
    expect(httpGet($loop, $port, '/api/snapshot', ['Authorization' => 'Bearer s3cret']))->toContain('200 OK');
    expect(httpGet($loop, $port, '/api/snapshot?token=s3cret'))->toContain('200 OK');
    expect(httpGet($loop, $port, '/api/snapshot', ['Cookie' => 'neo_monitor=s3cret']))->toContain('200 OK');

    $landing = httpGet($loop, $port, '/?token=s3cret');
    expect($landing)->toContain('303');
    expect($landing)->toContain('Set-Cookie: neo_monitor=s3cret');
    expect($landing)->toContain('HttpOnly');

    expect(httpGet($loop, $port, '/healthz'))->toContain('200 OK'); // проверка живости без токена

    $daemon->stop();
});

it('на loopback чужой Host отклоняется (защита от DNS rebinding)', function () {
    $loop = new StreamLoop();
    $daemon = daemonFor($loop);

    expect(httpGet($loop, $daemon->httpPort(), '/api/snapshot', ['Host' => 'evil.example.com']))->toContain('403');

    $daemon->stop();
});

it('история пишется в отдельный sqlite и читается через API', function () {
    $path = sys_get_temp_dir() . '/neo_monitor_' . bin2hex(random_bytes(4)) . '.sqlite';
    $store = new MetricStore($path, 24);
    $loop = new StreamLoop();
    $daemon = daemonFor($loop, '', $store);

    sendUdp($daemon->udpPort(), Wire::encodeRequest(Wire::TYPE_REQ, 77, 200, Wire::FLAG_SLOW, 1, 450_000, 450_000, 1_000, 0, 0, 0, 2_000, 'GET /slow', [9 => [1, 1_000, 1_000, 'select slow']]));
    pump($loop);
    $daemon->tick(); // flush_seconds = 1: запись на каждом тике

    $routes = httpGet($loop, $daemon->httpPort(), '/api/routes?minutes=5');
    $slow = httpGet($loop, $daemon->httpPort(), '/api/slow?minutes=5');
    $sql = httpGet($loop, $daemon->httpPort(), '/api/sql?minutes=5');
    $history = httpGet($loop, $daemon->httpPort(), '/api/history?minutes=5');

    expect($routes)->toContain('GET /slow');
    expect($slow)->toContain('select slow');
    expect($sql)->toContain('select slow');
    expect($history)->toContain('"series"');
    expect($store->routes(0)[0]['count'])->toBe(1);

    $daemon->stop();

    foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
        @unlink($file);
    }
});

it('MetricStore чистит устаревшие данные и не падает на недоступном пути', function () {
    $path = sys_get_temp_dir() . '/neo_monitor_' . bin2hex(random_bytes(4)) . '.sqlite';
    $store = new MetricStore($path, 1);
    $pending = ['routes' => [], 'sql' => [], 'text' => [], 'slow' => []];

    $store->write(time() - 7200, $pending, ['rps' => 1]);
    $store->write(time(), $pending, ['rps' => 2]);
    $store->prune(time());

    expect(array_column($store->series(0), 'rps'))->toBe([2.0]);

    foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
        @unlink($file);
    }

    $broken = new MetricStore('/proc/definitely/not/writable/db.sqlite');
    $broken->write(time(), $pending, []);

    expect($broken->available())->toBeFalse();
    expect($broken->series(0))->toBe([]);
});
