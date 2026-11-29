<?php

declare(strict_types=1);

use Neo\Foundation\Runtime\Context;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Neo\Network\Http\Routing\Route;
use Neo\Network\UDP\Server\Monitor\Agent\RequestObserver;
use Neo\Network\UDP\Server\Monitor\Agent\RequestStat;
use Neo\Network\UDP\Server\Monitor\Agent\UdpSender;
use Neo\Network\UDP\Server\Monitor\Wire\Wire;

/** Слушающий UDP-сокет на свободном порту: «демон» для проверки того, что реально уходит по сети. */
function udpListener(): array
{
    $socket = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
    $port = (int) substr((string) stream_socket_get_name($socket, false), strrpos((string) stream_socket_get_name($socket, false), ':') + 1);
    stream_set_blocking($socket, false);

    return [$socket, $port];
}

function udpDrain($socket): array
{
    usleep(20_000);
    $out = [];

    while (($packet = @stream_socket_recvfrom($socket, 65535)) !== false && $packet !== '') {
        $out[] = $packet;
    }

    return $out;
}

function fakeRequest(?string $routeUri = '/users/{id}'): Request
{
    $request = new Request([], [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users/1'], '');

    return $routeUri === null ? $request : $request->setRoute(new Route('GET', $routeUri, fn () => 'x'));
}

it('sync: на запрос уходит один пакет REQ с маршрутом, SQL и фазами', function () {
    [$socket, $port] = udpListener();
    $observer = new RequestObserver(new UdpSender('127.0.0.1', $port), 300_000, true);

    $token = $observer->begin();
    $observer->onQuery('select * from users where id = ?', [1], 1.5);
    $observer->onQuery('select * from users where id = ?', [2], 0.5);
    $observer->onPoolWait(0.002);
    $observer->phase('view', 3.0);
    $observer->emitted($token);
    $observer->finished($token, fakeRequest(), new Response('ok', 200));

    $packets = udpDrain($socket);

    expect($packets)->toHaveCount(1);

    $m = Wire::decode($packets[0]);

    expect($m['type'])->toBe(Wire::TYPE_REQ);
    expect($m['pid'])->toBe(getmypid());
    expect($m['route'])->toBe('GET /users/{id}');
    expect($m['status'])->toBe(200);
    expect($m['queries_total'])->toBe(2);
    expect($m['db_us'])->toBe(2_000);
    expect($m['pool_us'])->toBe(2_000);
    expect($m['view_us'])->toBe(3_000);
    expect(array_values($m['queries'])[0][0])->toBe(2);
    expect(array_values($m['queries'])[0][3])->toBe('select * from users where id = ?');
    expect(Context::get(RequestObserver::KEY))->toBeNull();

    fclose($socket);
});

it('sync: повторный SQL не отправляет текст заново, а запрос без маршрута получает имя (no route)', function () {
    [$socket, $port] = udpListener();
    $observer = new RequestObserver(new UdpSender('127.0.0.1', $port), 300_000, false);

    for ($i = 0; $i < 2; $i++) {
        $token = $observer->begin();
        $observer->onQuery('select 1', [], 0.1);
        $observer->finished($token, fakeRequest(null), new Response('', 404));
    }

    [$first, $second] = array_map(Wire::decode(...), udpDrain($socket));

    expect($first['route'])->toBe('(no route)');
    expect(array_values($first['queries'])[0][3])->toBe('select 1');
    expect(array_values($second['queries'])[0][3])->toBeNull();

    fclose($socket);
});

it('помечает медленные запросы и прерванные (без ответа)', function () {
    [$socket, $port] = udpListener();
    $observer = new RequestObserver(new UdpSender('127.0.0.1', $port), 1, false); // порог 1 мкс: всё медленное

    $token = $observer->begin();
    usleep(50);
    $observer->finished($token, fakeRequest(), null);

    $m = Wire::decode(udpDrain($socket)[0]);

    expect($m['flags'] & Wire::FLAG_SLOW)->toBe(Wire::FLAG_SLOW);
    expect($m['flags'] & Wire::FLAG_ABORTED)->toBe(Wire::FLAG_ABORTED);
    expect($m['status'])->toBe(0);

    fclose($socket);
});

it('слушатели SQL и пула ничего не делают вне запроса', function () {
    $observer = new RequestObserver(new UdpSender('127.0.0.1', 9), 300_000);

    $observer->onQuery('select 1', [], 1.0);
    $observer->onPoolWait(0.1);
    $observer->phase('view', 1.0);

    expect(Context::get(RequestObserver::KEY))->toBeNull();
});

it('не роняет запрос, если демон не запущен', function () {
    $observer = new RequestObserver(new UdpSender('127.0.0.1', 1), 300_000);

    $token = $observer->begin();
    $observer->finished($token, fakeRequest(), new Response('ok', 200));

    expect(true)->toBeTrue();
});

it('агрегация: копит запросы воркера и раз в секунду шлёт BATCH с гистограммой и SQL', function () {
    [$socket, $port] = udpListener();
    $observer = new RequestObserver(new UdpSender('127.0.0.1', $port), 300_000, false);

    $timers = [];
    $observer->startAggregationOn(
        function (float $s, Closure $cb) use (&$timers): int {
            $timers[] = $cb;

            return count($timers);
        },
        function (int $id): void {},
        fn (): array => ['coroutines' => 7, 'pool' => [4, 3, 1, 8, 0]],
        false,
    );

    for ($i = 0; $i < 5; $i++) {
        $token = $observer->begin();
        $observer->onQuery('select 1', [], 0.4);
        $observer->emitted($token);
        $observer->finished($token, fakeRequest(), new Response('ok', $i === 0 ? 500 : 200));
    }

    expect(udpDrain($socket))->toBe([]); // пока таймер не сработал, по сети ничего не уходит

    $observer->flush();

    $m = Wire::decode(udpDrain($socket)[0]);
    $route = $m['routes']['GET /users/{id}'];

    expect($m['type'])->toBe(Wire::TYPE_BATCH);
    expect($m['coroutines'])->toBe(7);
    expect($m['pool']['max'])->toBe(8);
    expect($route['count'])->toBe(5);
    expect($route['s2'])->toBe(4);
    expect($route['s5'])->toBe(1);
    expect($route['db_n'])->toBe(5);
    expect(array_sum($route['hist']))->toBe(5);
    expect(array_values($m['queries'])[0][0])->toBe(5);

    $observer->stopAggregation();
    fclose($socket);
});

it('RequestStat считает до 16 разных шаблонов SQL и общее число запросов', function () {
    $stat = new RequestStat(hrtime(true));

    for ($i = 0; $i < 40; $i++) {
        $stat->query("select $i", 0.1);
    }

    $stat->query('select 0', 0.2);

    expect($stat->dbCount)->toBe(41);
    expect(count($stat->queries))->toBe(16);
    expect($stat->queries[crc32('select 0')][0])->toBe(2);
});
