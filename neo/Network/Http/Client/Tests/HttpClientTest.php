<?php

declare(strict_types=1);

use Neo\Network\Http\Client\Exceptions\ConnectionException;
use Neo\Network\Http\Client\Exceptions\HttpClientException;
use Neo\Network\Http\Client\Exceptions\InvalidResponseException;
use Neo\Network\Http\Client\Exceptions\RequestException;
use Neo\Network\Http\Client\Exceptions\StrayRequestException;
use Neo\Network\Http\Client\Exceptions\TimeoutException;
use Neo\Network\Http\Client\Exceptions\TooManyRedirectsException;
use Neo\Network\Http\Client\Factory;
use Neo\Network\Http\Client\PendingRequest;
use Neo\Network\Http\Client\PreparedRequest;
use Neo\Network\Http\Client\Response;
use Neo\Network\Http\Client\Support\Headers;
use Neo\Network\Http\Client\Support\Url;
use Neo\Network\Http\Client\Tests\Support\TestServers;
use Neo\Network\Http\Client\Transport\CurlTransport;

/**
 * Тесты ходят в настоящую сеть (localhost): `php -S` и сырой TCP-сервер с заготовленными ответами.
 * Именно так проверяется главное требование клиента: статус всегда совпадает с тем, что прислал сервер.
 */

$client = static fn (array $defaults = []): PendingRequest => TestServers::client($defaults);

/** Выполняет $fn и возвращает пойманное исключение (или null). */
$caught = static function (Closure $fn): ?Throwable {
    try {
        $fn();
    } catch (Throwable $e) {
        return $e;
    }

    return null;
};

// =====================================================================================
// Статус: главное требование
// =====================================================================================

it('возвращает ровно тот статус, который прислал сервер', function (int $code) use ($client) {
    $response = $client()->get(TestServers::http() . "/status/{$code}");

    expect($response->status())->toBe($code);
})->with([[200], [201], [202], [204], [301], [400], [401], [403], [404], [409], [422], [429], [500], [502], [503], [504]]);

it('4xx и 5xx возвращаются ответом с телом, а не пропадают', function () use ($client) {
    $response = $client()->withoutRedirecting()->get(TestServers::http() . '/status/404');

    expect($response->status())->toBe(404)
        ->and($response->failed())->toBeTrue()
        ->and($response->successful())->toBeFalse()
        ->and($response->clientError())->toBeTrue()
        ->and($response->json('error'))->toBe('status 404');
});

it('классы статусов не пересекаются', function () use ($client) {
    $ok = $client()->get(TestServers::http() . '/status/200');
    $created = $client()->get(TestServers::http() . '/status/201');
    $boom = $client()->get(TestServers::http() . '/status/500');

    expect($ok->ok())->toBeTrue()
        ->and($ok->failed())->toBeFalse()
        ->and($created->ok())->toBeFalse()
        ->and($created->successful())->toBeTrue()
        ->and($created->created())->toBeTrue()
        ->and($boom->serverError())->toBeTrue()
        ->and($boom->clientError())->toBeFalse();
});

it('100 Continue перед ответом 404 не подменяет итоговый статус', function () use ($client) {
    $response = $client()->get(TestServers::raw() . '/continue-404');

    expect($response->status())->toBe(404)
        ->and($response->body())->toBe('nope')
        ->and($response->failed())->toBeTrue();
});

it('103 Early Hints перед 200: статус 200, заголовки только итогового ответа', function () use ($client) {
    $response = $client()->get(TestServers::raw() . '/early-hints-200');

    expect($response->status())->toBe(200)
        ->and($response->body())->toBe('ok')
        ->and($response->hasHeader('Link'))->toBeFalse();
});

it('статус без текста причины (418) разбирается, причина берётся стандартная', function () use ($client) {
    $response = $client()->get(TestServers::raw() . '/no-reason-418');

    expect($response->status())->toBe(418)->and($response->reason())->toBe("I'm a teapot");
});

it('chunked-ответ 503 с трейлерами: статус 503, тело целое, трейлер не ломает разбор', function () use ($client) {
    $response = $client()->get(TestServers::raw() . '/chunked-trailer-503');

    expect($response->status())->toBe(503)
        ->and($response->body())->toBe('hello')
        ->and($response->hasHeader('X-T'))->toBeFalse();
});

it('ответ прокси «200 Connection established» не становится статусом ответа', function () use ($client) {
    $response = $client()
        ->withProxy(TestServers::raw())
        ->withCurlOptions([CURLOPT_HTTPPROXYTUNNEL => true])
        ->get('http://tunnel.invalid/anything');

    expect($response->status())->toBe(404)->and($response->body())->toBe('inner-404');
});

it('обрыв тела (Content-Length больше пришедшего) это исключение, а не усечённый «успех»', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->get(TestServers::raw() . '/truncated'));

    expect($e)->toBeInstanceOf(ConnectionException::class)
        ->and($e->curlErrno)->toBe(18);
});

it('не-HTTP мусор вместо ответа это исключение', function () use ($client, $caught) {
    expect($caught(fn () => $client()->get(TestServers::raw() . '/garbage')))->toBeInstanceOf(HttpClientException::class);
});

it('одни только 100 Continue и обрыв это исключение, а не статус 100 или 200', function () use ($client, $caught) {
    expect($caught(fn () => $client()->get(TestServers::raw() . '/only-continue')))->toBeInstanceOf(HttpClientException::class);
});

it('если cURL видит статус, которого нет в разобранных заголовках, ответ отклоняется', function () use ($client, $caught) {
    # «ICY 200 OK» cURL засчитывает как HTTP 200 по HTTP200ALIASES, а в наших заголовках статус-строки нет.
    $e = $caught(fn () => $client()
        ->withCurlOptions([CURLOPT_HTTP200ALIASES => ['ICY']])
        ->get(TestServers::raw() . '/icy'));

    expect($e)->toBeInstanceOf(InvalidResponseException::class);
});

it('пользовательские CURLOPT_* не могут включить FAILONERROR и потерять тело ошибки', function () use ($client) {
    $response = $client()
        ->withCurlOptions([CURLOPT_FAILONERROR => true, CURLOPT_FOLLOWLOCATION => true])
        ->get(TestServers::http() . '/status/404');

    expect($response->status())->toBe(404)->and($response->json('error'))->toBe('status 404');
});

// =====================================================================================
// Редиректы
// =====================================================================================

it('идёт по редиректам и возвращает статус последнего ответа', function () use ($client) {
    $response = $client()->get(TestServers::http() . '/redirect/3/302');

    expect($response->status())->toBe(200)
        ->and($response->effectiveUri())->toEndWith('/echo')
        ->and($response->redirects())->toHaveCount(3)
        ->and($response->redirects()[0]['status'])->toBe(302)
        ->and($response->stats()['redirect_count'])->toBe(3);
});

it('редирект на ошибку возвращает статус ошибки, а не 200 и не 302', function () use ($client) {
    $response = $client()->get(TestServers::http() . '/redirect-to?status=302&to=' . rawurlencode('/status/404'));

    expect($response->status())->toBe(404);
});

it('withoutRedirecting возвращает 3xx как есть вместе с Location', function () use ($client) {
    $response = $client()->withoutRedirecting()->get(TestServers::http() . '/redirect/1/302');

    expect($response->status())->toBe(302)
        ->and($response->redirect())->toBeTrue()
        ->and($response->header('Location'))->toBe('/echo');
});

it('301 меняет POST на GET и отбрасывает тело', function () use ($client) {
    $response = $client()->post(TestServers::http() . '/redirect/1/301', ['a' => 1]);

    expect($response->json('method'))->toBe('GET')->and($response->json('body'))->toBe('');
});

it('307 и 308 сохраняют метод и тело', function (int $status) use ($client) {
    $response = $client()->post(TestServers::http() . "/redirect/1/{$status}", ['a' => 1]);

    expect($response->json('method'))->toBe('POST')->and($response->json('body'))->toBe('{"a":1}');
})->with([[307], [308]]);

it('303 превращает DELETE в GET, и кастомный метод не «прилипает» к следующему запросу', function () use ($client) {
    $response = $client()->delete(TestServers::http() . '/redirect/1/303');

    expect($response->json('method'))->toBe('GET');
});

it('слишком длинная цепочка редиректов это TooManyRedirectsException', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->maxRedirects(2)->get(TestServers::http() . '/redirect/5/302'));

    expect($e)->toBeInstanceOf(TooManyRedirectsException::class);
});

it('бесконечный редирект останавливается', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->get(TestServers::raw() . '/redirect-loop'));

    expect($e)->toBeInstanceOf(TooManyRedirectsException::class);
});

it('3xx без Location возвращается ответом, а не зацикливается', function () use ($client) {
    expect($client()->get(TestServers::raw() . '/redirect-no-location')->status())->toBe(302);
});

it('Authorization остаётся при редиректе на тот же сервер и пропадает при редиректе на другой', function () use ($client) {
    $base = TestServers::http();
    $other = str_replace('127.0.0.1', 'localhost', $base);

    $same = $client()->withToken('secret')->get($base . '/redirect-to?to=' . rawurlencode('/echo'));
    $cross = $client()->withToken('secret')->get($base . '/redirect-to?to=' . rawurlencode($other . '/echo'));

    expect($same->json('headers.Authorization'))->toBe('Bearer secret')
        ->and($cross->status())->toBe(200)
        ->and($cross->json('headers.Authorization'))->toBeNull();
});

it('редирект на не-http схему отклоняется', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->get(TestServers::http() . '/redirect-to?to=' . rawurlencode('file:///etc/passwd')));

    expect($e)->toBeInstanceOf(InvalidResponseException::class);
});

// =====================================================================================
// Методы, тела, заголовки
// =====================================================================================

it('POST отправляет JSON по умолчанию', function () use ($client) {
    $response = $client()->post(TestServers::http() . '/echo', ['name' => 'Мария', 'tags' => ['a', 'b'], 'n' => 1.0]);

    expect($response->json('method'))->toBe('POST')
        ->and($response->json('headers.Content-Type'))->toBe('application/json')
        ->and($response->json('body'))->toBe('{"name":"Мария","tags":["a","b"],"n":1.0}');
});

it('asForm отправляет форму', function () use ($client) {
    $response = $client()->asForm()->post(TestServers::http() . '/echo', ['a' => 'x y', 'b' => ['c' => 1]]);

    expect($response->json('post.a'))->toBe('x y')
        ->and($response->json('post.b.c'))->toBe('1')
        ->and($response->json('headers.Content-Type'))->toBe('application/x-www-form-urlencoded');
});

it('PUT, PATCH и DELETE передают метод и тело', function (string $method) use ($client) {
    $response = $client()->send($method, TestServers::http() . '/echo', ['k' => 'v']);

    expect($response->json('method'))->toBe($method)->and($response->json('body'))->toBe('{"k":"v"}');
})->with([['PUT'], ['PATCH'], ['DELETE']]);

it('POST, PUT и PATCH без данных не зависают и шлют пустое тело', function (string $method) use ($client) {
    $response = $client()->send($method, TestServers::http() . '/echo');

    expect($response->json('method'))->toBe($method)->and($response->json('body'))->toBe('');
})->with([['POST'], ['PUT'], ['PATCH']]);

it('HEAD не ждёт тела', function () use ($client) {
    $response = $client()->timeout(3)->head(TestServers::http() . '/bytes?n=500');

    expect($response->status())->toBe(200)->and($response->body())->toBe('');
});

it('GET: данные и withQueryParameters сливаются в query', function () use ($client) {
    $response = $client()->withQueryParameters(['key' => 'k'])->get(TestServers::http() . '/echo?x=1', ['q' => 'a b', 'z' => [1, 2]]);

    expect($response->json('query'))->toBe(['x' => '1', 'key' => 'k', 'q' => 'a b', 'z' => ['1', '2']]);
});

it('baseUrl склеивается с путём, абсолютный URL базу отменяет', function () use ($client) {
    $base = TestServers::http();

    expect($client()->baseUrl($base)->get('/status/201')->status())->toBe(201)
        ->and($client()->baseUrl('http://never.invalid')->get($base . '/status/202')->status())->toBe(202);
});

it('withBody отправляет строку как есть с заданным Content-Type', function () use ($client) {
    $response = $client()->withBody('<a/>', 'application/xml')->post(TestServers::http() . '/echo');

    expect($response->json('body'))->toBe('<a/>')->and($response->json('headers.Content-Type'))->toBe('application/xml');
});

it('multipart: поля и файлы доходят до сервера', function () use ($client) {
    $path = tempnam(sys_get_temp_dir(), 'neo');
    file_put_contents($path, 'file-from-disk');

    $response = $client()
        ->attach('inline', 'abc', 'inline.txt')
        ->attachFile('disk', $path, 'disk.txt')
        ->post(TestServers::http() . '/echo', ['title' => 'T', 'meta' => ['a' => 'b']]);

    unlink($path);

    expect($response->json('post.title'))->toBe('T')
        ->and($response->json('post.meta.a'))->toBe('b')
        ->and($response->json('files.inline.size'))->toBe(3)
        ->and($response->json('files.disk.name'))->toBe('disk.txt')
        ->and($response->json('files.disk.size'))->toBe(14)
        ->and($response->json('headers.Content-Type'))->toStartWith('multipart/form-data; boundary=');
});

it('заголовки: токен, Basic, пользовательские, User-Agent и Accept', function () use ($client) {
    $response = $client()
        ->withToken('t0k')
        ->withHeaders(['X-Req' => 'r1'])
        ->withUserAgent('Test/1')
        ->acceptJson()
        ->get(TestServers::http() . '/echo');

    $basic = $client()->withBasicAuth('u', 'p')->get(TestServers::http() . '/echo');

    expect($response->json('headers.Authorization'))->toBe('Bearer t0k')
        ->and($response->json('headers.X-Req'))->toBe('r1')
        ->and($response->json('headers.User-Agent'))->toBe('Test/1')
        ->and($response->json('headers.Accept'))->toBe('application/json')
        ->and($basic->json('headers.Authorization'))->toBe('Basic ' . base64_encode('u:p'));
});

it('Expect: 100-continue не отправляется даже на больших телах', function () use ($client) {
    $response = $client()->post(TestServers::http() . '/echo', ['blob' => str_repeat('x', 2_000_000)]);

    expect($response->status())->toBe(200)->and($response->json('headers'))->not->toHaveKey('Expect');
});

it('заголовки ответа: повторяющиеся значения не теряются, регистр имени не важен', function () use ($client) {
    $response = $client()->get(TestServers::http() . '/headers');

    expect($response->headerValues('set-cookie'))->toBe(['a=1', 'b=2'])
        ->and($response->header('X-MULTI'))->toBe('one, two')
        ->and($response->headers())->toHaveKey('Set-Cookie');
});

it('сложенный (obs-fold) заголовок склеивается', function () use ($client) {
    expect($client()->get(TestServers::raw() . '/folded')->header('X-Long'))->toBe('first second');
});

it('gzip-ответ распаковывается', function () use ($client) {
    expect($client()->get(TestServers::http() . '/gzip')->json('gzip'))->toBeTrue();
});

it('инъекция заголовков через CR/LF отклоняется до отправки', function () use ($client) {
    expect(fn () => $client()->withHeader('X-A', "v\r\nX-Evil: 1"))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $client()->withHeader("X\r\nEvil", 'v'))->toThrow(InvalidArgumentException::class);
});

it('некорректные адреса отклоняются до обращения к сети', function (string $url) use ($client) {
    expect(fn () => $client()->get($url))->toThrow(InvalidArgumentException::class);
})->with([['file:///etc/passwd'], ['ftp://example.com/x'], ['/relative'], ['http://exa mple.com'], ["http://example.com/\r\nX: y"]]);

// =====================================================================================
// Ошибки соединения и таймауты
// =====================================================================================

it('отказ в соединении это ConnectionException с кодом cURL 7', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->get('http://127.0.0.1:' . TestServers::closedPort() . '/x?token=SECRET'));

    expect($e)->toBeInstanceOf(ConnectionException::class)
        ->and($e->curlErrno)->toBe(7)
        ->and($e->isSafeToRetry())->toBeTrue()
        ->and($e->getMessage())->not->toContain('SECRET');
});

it('таймаут это TimeoutException и не растягивается', function () use ($client, $caught) {
    $started = microtime(true);
    $e = $caught(fn () => $client()->timeout(0.3)->get(TestServers::http() . '/slow?seconds=3'));

    expect($e)->toBeInstanceOf(TimeoutException::class)
        ->and(microtime(true) - $started)->toBeLessThan(2.0);
});

it('несуществующий домен это ConnectionException', function () use ($client, $caught) {
    expect($caught(fn () => $client()->get('http://no-such-host.invalid/')))->toBeInstanceOf(ConnectionException::class);
});

it('ограничение размера тела: превышение это исключение, а не обрезанный ответ', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->maxResponseSize(100)->get(TestServers::http() . '/bytes?n=5000'));

    expect($e)->toBeInstanceOf(HttpClientException::class)
        ->and($e)->not->toBeInstanceOf(ConnectionException::class)
        ->and($e->getMessage())->toContain('100');
});

// =====================================================================================
// sink
// =====================================================================================

it('sink: успешное тело пишется в файл, в памяти пусто', function () use ($client) {
    $path = sys_get_temp_dir() . '/neo-sink-' . bin2hex(random_bytes(4));
    $response = $client()->sink($path)->get(TestServers::http() . '/bytes?n=100000');

    expect($response->status())->toBe(200)
        ->and($response->body())->toBe('')
        ->and($response->sinkPath())->toBe($path)
        ->and(filesize($path))->toBe(100000)
        ->and(file_exists($path . '.part'))->toBeFalse();

    unlink($path);
});

it('sink: страница ошибки не попадает в файл', function () use ($client) {
    $path = sys_get_temp_dir() . '/neo-sink-' . bin2hex(random_bytes(4));
    $response = $client()->sink($path)->get(TestServers::http() . '/status/404');

    expect($response->status())->toBe(404)
        ->and($response->json('error'))->toBe('status 404')
        ->and(file_exists($path))->toBeFalse()
        ->and(file_exists($path . '.part'))->toBeFalse();
});

it('sink: оборванная загрузка не оставляет файла', function () use ($client, $caught) {
    $path = sys_get_temp_dir() . '/neo-sink-' . bin2hex(random_bytes(4));
    $e = $caught(fn () => $client()->sink($path)->get(TestServers::raw() . '/truncated'));

    expect($e)->toBeInstanceOf(ConnectionException::class)
        ->and(file_exists($path))->toBeFalse()
        ->and(file_exists($path . '.part'))->toBeFalse();
});

// =====================================================================================
// throw / ошибки как исключения
// =====================================================================================

it('throw(): 404 становится RequestException с настоящим статусом и ответом', function () use ($client, $caught) {
    $e = $caught(fn () => $client()->throw()->get(TestServers::http() . '/status/404?api_key=SECRET'));

    expect($e)->toBeInstanceOf(RequestException::class)
        ->and($e->getCode())->toBe(404)
        ->and($e->response->status())->toBe(404)
        ->and($e->response->json('error'))->toBe('status 404')
        ->and($e->getMessage())->toContain('404')
        ->and($e->getMessage())->not->toContain('SECRET');
});

it('throw() на успешном ответе ничего не бросает, throwIf учитывает условие', function () use ($client) {
    $ok = $client()->throw()->get(TestServers::http() . '/status/200');
    $skipped = $client()->throwIf(fn (Response $r) => $r->status() === 500)->get(TestServers::http() . '/status/404');

    expect($ok->status())->toBe(200)->and($skipped->status())->toBe(404);
});

it('throw($callback) вызывается перед броском', function () use ($client, $caught) {
    $seen = null;

    $caught(function () use ($client, &$seen) {
        $client()->throw(function (Response $r, RequestException $e) use (&$seen) {
            $seen = $r->status();
        })->get(TestServers::http() . '/status/422');
    });

    expect($seen)->toBe(422);
});

it('$response->throw() и throwUnlessStatus() для строгой проверки контракта', function () use ($client, $caught) {
    $created = $client()->get(TestServers::http() . '/status/200');

    expect($caught(fn () => $created->throw()))->toBeNull()
        ->and($caught(fn () => $created->throwUnlessStatus(201)))->toBeInstanceOf(RequestException::class)
        ->and($created->throwUnlessStatus(200, 201))->toBe($created);
});

it('конфиг throw=true включает исключения для всех запросов', function () use ($client, $caught) {
    $e = $caught(fn () => $client(['throw' => true])->get(TestServers::http() . '/status/500'));

    expect($e)->toBeInstanceOf(RequestException::class)->and($e->getCode())->toBe(500);
});

// =====================================================================================
// retry, fake, pool: на подменённом транспорте
// =====================================================================================

it('retry: 503, 503, затем 200, итог 200 за три попытки', function () {
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->sequence()->push('', 503)->push('', 503)->push('', 200)]);

    $response = $http->request()->retry(3, 0)->get('https://api.test/x');

    expect($response->status())->toBe(200);
    $http->assertSentCount(3);
});

it('retry: POST при 500 не повторяется (риск дубликата), при 429 повторяется', function () use ($caught) {
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->sequence()->push('', 500)->push('', 200)]);

    $e = $caught(fn () => $http->request()->retry(3, 0)->post('https://api.test/orders', ['a' => 1]));

    expect($e)->toBeInstanceOf(RequestException::class);
    $http->assertSentCount(1);

    $http2 = new Factory(new CurlTransport());
    $http2->fake(['*' => $http2->sequence()->push('', 429)->push('', 201)]);

    expect($http2->request()->retry(3, 0)->post('https://api.test/orders')->status())->toBe(201);
    $http2->assertSentCount(2);
});

it('retry: 404 не повторяется и сообщается ошибкой, retry(throw: false) возвращает ответ', function () use ($caught) {
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->response('', 404)]);

    expect($caught(fn () => $http->request()->retry(3, 0)->get('https://api.test/x')))->toBeInstanceOf(RequestException::class);

    $http->assertSentCount(1);

    $returned = $http->request()->retry(3, 0, null, false)->get('https://api.test/x');

    expect($returned->status())->toBe(404);
});

it('retry: сбой соединения повторяется, исчерпание попыток бросает последнее исключение', function () use ($caught) {
    $down = new ConnectionException('cURL error 7: refused', 7, 'https://api.test/x');
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->sequence()->pushThrowable($down)->pushThrowable($down)->push(['ok' => true])]);

    expect($http->request()->retry(3, 0)->get('https://api.test/x')->json('ok'))->toBeTrue();

    $http2 = new Factory(new CurlTransport());
    $http2->fake(['*' => $http2->sequence()->pushThrowable($down)->pushThrowable($down)]);

    expect($caught(fn () => $http2->request()->retry(2, 0)->get('https://api.test/x')))->toBe($down);
});

it('retry: своё правило $when заменяет стандартное', function () {
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->sequence()->push('', 404)->push('', 200)]);

    $response = $http->request()
        ->retry(2, 0, fn (Throwable $e) => $e instanceof RequestException && $e->response->status() === 404)
        ->get('https://api.test/x');

    expect($response->status())->toBe(200);
});

it('fake: шаблоны, JSON-ответы, запись запросов и assertSent', function () {
    $http = new Factory(new CurlTransport());
    $http->fake([
        'api.test/users/*' => $http->response(['id' => 7, 'name' => 'Ann'], 201, ['X-Id' => '7']),
        'api.test/boom' => $http->response('fail', 500),
        '*' => $http->response('', 404),
    ]);

    $user = $http->request()->withToken('t')->post('https://api.test/users/new', ['name' => 'Ann']);
    $boom = $http->request()->get('https://api.test/boom');
    $other = $http->request()->get('https://elsewhere.test/');

    expect($user->status())->toBe(201)
        ->and($user->json('id'))->toBe(7)
        ->and($user['name'])->toBe('Ann')
        ->and($user->header('X-Id'))->toBe('7')
        ->and($boom->serverError())->toBeTrue()
        ->and($other->notFound())->toBeTrue();

    $http->assertSent(fn (PreparedRequest $r) => $r->method === 'POST' && $r->data() === ['name' => 'Ann'] && $r->header('Authorization') === 'Bearer t');
    $http->assertNotSent(fn (PreparedRequest $r) => $r->method === 'DELETE');
    $http->assertSentCount(3);
});

it('fake: preventStrayRequests запрещает незапланированные запросы', function () use ($caught) {
    $http = new Factory(new CurlTransport());
    $http->fake(['api.test/*' => $http->response('')])->preventStrayRequests();

    expect($http->request()->get('https://api.test/a')->status())->toBe(200)
        ->and($caught(fn () => $http->request()->get('https://other.test/')))->toBeInstanceOf(StrayRequestException::class);
});

it('fake: замыкание получает запрос, исключение в заглушке бросается', function () use ($caught) {
    $http = new Factory(new CurlTransport());
    $http->fake([
        'api.test/echo' => fn (PreparedRequest $r) => $http->response(['got' => $r->data()]),
        'api.test/down' => new ConnectionException('refused', 7),
    ]);

    expect($http->request()->post('https://api.test/echo', ['a' => 1])->json('got'))->toBe(['a' => 1])
        ->and($caught(fn () => $http->request()->get('https://api.test/down')))->toBeInstanceOf(ConnectionException::class);
});

it('fake: итоговый статус вне 200–599 отклоняется так же, как в настоящем транспорте', function () {
    $http = new Factory(new CurlTransport());

    expect(fn () => $http->response('', 100))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $http->response('', 0))->toThrow(InvalidArgumentException::class);
});

it('pool: результаты с теми же ключами, сбой одного запроса не отменяет остальные', function () {
    $http = new Factory(new CurlTransport());
    $http->fake([
        'a.test/*' => $http->response(['n' => 'a']),
        'b.test/*' => new ConnectionException('refused', 7),
        'c.test/*' => $http->response('', 503),
    ]);

    $results = $http->pool([
        'a' => fn (PendingRequest $h) => $h->get('https://a.test/x'),
        'b' => fn (PendingRequest $h) => $h->get('https://b.test/x'),
        'c' => fn (PendingRequest $h) => $h->throw()->get('https://c.test/x'),
    ]);

    expect(array_keys($results))->toBe(['a', 'b', 'c'])
        ->and($results['a'])->toBeInstanceOf(Response::class)
        ->and($results['a']->json('n'))->toBe('a')
        ->and($results['b'])->toBeInstanceOf(ConnectionException::class)
        ->and($results['c'])->toBeInstanceOf(RequestException::class);
});

it('pool на настоящем сервере', function () use ($client) {
    $http = new Factory(new CurlTransport(), ['timeout' => 10]);
    $base = TestServers::http();

    $results = $http->pool([
        fn (PendingRequest $h) => $h->withoutProxy()->get($base . '/status/200'),
        fn (PendingRequest $h) => $h->withoutProxy()->get($base . '/status/404'),
    ]);

    expect($results[0]->status())->toBe(200)->and($results[1]->status())->toBe(404);
});

it('beforeSending и afterReceiving могут менять запрос и ответ', function () {
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->response('body')]);
    $seen = [];

    $response = $http->request()
        ->beforeSending(fn (PreparedRequest $r) => $r->withHeaders($r->headers->with('X-Trace', 'abc')))
        ->afterReceiving(function (Response $r) use (&$seen) {
            $seen[] = $r->status();
        })
        ->get('https://api.test/x');

    expect($response->request()->header('X-Trace'))->toBe('abc')->and($seen)->toBe([200]);
});

// =====================================================================================
// Response и вспомогательные классы
// =====================================================================================

it('Response: json по точечному ключу, значение по умолчанию, jsonOrFail, collect', function () {
    $http = new Factory(new CurlTransport());
    $http->fake(['*' => $http->response(['a' => ['b' => [1, 2, 3]], 'zero' => 0, 'nil' => null])]);
    $r = $http->request()->get('https://x.test/');

    expect($r->json('a.b'))->toBe([1, 2, 3])
        ->and($r->json('a.x', 'def'))->toBe('def')
        ->and($r->json('zero'))->toBe(0)
        ->and($r->json('nil', 'dflt'))->toBeNull()
        ->and($r->collect('a.b')->count())->toBe(3)
        ->and(isset($r['a']))->toBeTrue()
        ->and((string) $r)->toContain('"zero":0');

    $text = (new Factory(new CurlTransport()))->fake(['*' => 'not json'])->request()->get('https://x.test/');

    expect($text->json())->toBeNull()
        ->and(fn () => $text->jsonOrFail())->toThrow(JsonException::class);
});

it('Headers: регистр не важен, неизменяемость, проверка имён', function () {
    $h = new Headers(['Content-Type' => 'a', 'X-Many' => ['1', '2']]);
    $changed = $h->with('content-type', 'b')->withAdded('X-Many', '3');

    expect($h->get('CONTENT-TYPE'))->toBe('a')
        ->and($changed->get('Content-Type'))->toBe('b')
        ->and($changed->all('x-many'))->toBe(['1', '2', '3'])
        ->and($changed->without('X-Many')->has('x-many'))->toBeFalse()
        ->and($h->lines())->toBe(['Content-Type: a', 'X-Many: 1', 'X-Many: 2'])
        ->and(fn () => new Headers(['Bad Name' => 'x']))->toThrow(InvalidArgumentException::class);
});

it('Url::resolve: относительные, абсолютные и dot-сегменты (RFC 3986)', function (string $base, string $location, string $expected) {
    expect(Url::resolve($base, $location))->toBe($expected);
})->with([
    ['http://h/a/b/c?x=1', '/d', 'http://h/d'],
    ['http://h/a/b/c?x=1', 'd', 'http://h/a/b/d'],
    ['http://h/a/b/c', '../d', 'http://h/a/d'],
    ['http://h/a/b/c', '../../../d', 'http://h/d'],
    ['http://h/a/b/c', './d?y=2', 'http://h/a/b/d?y=2'],
    ['http://h:8080/a', '/b#frag', 'http://h:8080/b'],
    ['http://h/a', '//other/z', 'http://other/z'],
    ['http://h/a', 'https://other/z', 'https://other/z'],
    ['http://h/a/b?x=1', '?y=2', 'http://h/a/b?y=2'],
    ['http://h/a/b', '', 'http://h/a/b'],
]);

it('Url: origin различает схему, хост и порт; safe убирает секреты', function () {
    expect(Url::origin('http://H:80/a'))->toBe(Url::origin('http://h/b'))
        ->and(Url::origin('https://h/a'))->not->toBe(Url::origin('http://h/a'))
        ->and(Url::origin('http://h:81/a'))->not->toBe(Url::origin('http://h/a'))
        ->and(Url::safe('https://user:pass@h:8443/p/a?token=S#f'))->toBe('https://h:8443/p/a');
});
