<?php

declare(strict_types=1);

use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Http\Server\Socket\Connection;
use Neo\Network\Http\Server\Socket\HttpParser;
use Neo\Network\Http\Server\Socket\Multipart;
use Neo\Network\Http\Server\Socket\ParsedRequest;
use Neo\Network\Http\Server\Socket\SocketServer;
use Neo\Network\Http\Server\Socket\StaticFiles;

// ---------------------------------------------------------------- парсер

it('разбирает запрос с телом по Content-Length', function () {
    $p = new HttpParser();
    $p->feed("POST /a/b?x=1&y=2 HTTP/1.1\r\nHost: t\r\nContent-Length: 5\r\nX-Dup: 1\r\nX-Dup: 2\r\n\r\nhello");
    $r = $p->parse();

    expect($r)->toBeInstanceOf(ParsedRequest::class);
    expect($r->method)->toBe('POST');
    expect($r->path)->toBe('/a/b');
    expect($r->query)->toBe('x=1&y=2');
    expect($r->body)->toBe('hello');
    expect($r->header('x-dup'))->toBe('1, 2');
    expect($r->keepAlive)->toBeTrue();
    expect($p->buffered())->toBe(0);
});

it('ждёт недостающие байты и разбирает pipelining', function () {
    $p = new HttpParser();
    $p->feed("GET /one HTTP/1.1\r\nHost: t\r\n\r\nGET /two HTTP/1.1\r\nHos");

    expect($p->parse()->path)->toBe('/one');
    expect($p->parse())->toBeNull();

    $p->feed("t: t\r\nConnection: close\r\n\r\n");
    $second = $p->parse();

    expect($second->path)->toBe('/two');
    expect($second->keepAlive)->toBeFalse();
});

it('декодирует chunked-тело, в том числе пришедшее частями', function () {
    $p = new HttpParser();
    $p->feed("POST /c HTTP/1.1\r\nHost: t\r\nTransfer-Encoding: chunked\r\n\r\n3\r\nabc\r\n");
    expect($p->parse())->toBeNull();

    $p->feed("2;ext=1\r\nde\r\n0\r\n\r\n");
    expect($p->parse()->body)->toBe('abcde');
});

it('отклоняет двусмысленные и некорректные запросы', function () {
    $cases = [
        "GARBAGE\r\n\r\n" => 400,
        "GET / HTTP/2.0\r\nHost: t\r\n\r\n" => 505,
        "POST / HTTP/1.1\r\nContent-Length: 1\r\nTransfer-Encoding: chunked\r\n\r\n" => 400,
        "POST / HTTP/1.1\r\nContent-Length: 1\r\nContent-Length: 2\r\n\r\nxx" => 400,
        "POST / HTTP/1.1\r\nContent-Length: abc\r\n\r\n" => 400,
        "POST / HTTP/1.1\r\nTransfer-Encoding: gzip\r\n\r\n" => 501,
        "GET / HTTP/1.1\r\nBad Header: x\r\n\r\n" => 400,
    ];

    foreach ($cases as $raw => $status) {
        $p = new HttpParser();
        $p->feed($raw);
        expect($p->parse())->toBe($status);
    }

    $big = new HttpParser(10);
    $big->feed("POST / HTTP/1.1\r\nContent-Length: 11\r\n\r\n");
    expect($big->parse())->toBe(413);
});

it('просит отправить 100 Continue один раз', function () {
    $p = new HttpParser();
    $p->feed("POST / HTTP/1.1\r\nHost: t\r\nExpect: 100-continue\r\nContent-Length: 3\r\n\r\n");

    expect($p->parse())->toBeNull();
    expect($p->wantsContinue())->toBeTrue();
    expect($p->wantsContinue())->toBeFalse();
});

// ---------------------------------------------------------------- multipart

it('разбирает multipart: поля, вложенные имена и файлы', function () {
    $b = 'XBOUNDARYX';
    $body = "--$b\r\nContent-Disposition: form-data; name=\"title\"\r\n\r\nПривет\r\n"
        . "--$b\r\nContent-Disposition: form-data; name=\"tags[]\"\r\n\r\na\r\n"
        . "--$b\r\nContent-Disposition: form-data; name=\"tags[]\"\r\n\r\nb\r\n"
        . "--$b\r\nContent-Disposition: form-data; name=\"user[name]\"\r\n\r\nIvan\r\n"
        . "--$b\r\nContent-Disposition: form-data; name=\"doc\"; filename=\"a.txt\"\r\nContent-Type: text/plain\r\n\r\nFILE-DATA\r\n"
        . "--$b--\r\n";

    expect(Multipart::boundary('multipart/form-data; boundary=XBOUNDARYX'))->toBe($b);

    [$post, $files, $temps] = Multipart::parse($body, $b);

    expect($post['title'])->toBe('Привет');
    expect($post['tags'])->toBe(['a', 'b']);
    expect($post['user']['name'])->toBe('Ivan');
    expect($files['doc']['name'])->toBe('a.txt');
    expect($files['doc']['type'])->toBe('text/plain');
    expect($files['doc']['size'])->toBe(9);
    expect(file_get_contents($files['doc']['tmp_name']))->toBe('FILE-DATA');
    expect($temps)->toHaveCount(1);

    foreach ($temps as $path) {
        unlink($path);
    }
});

// ---------------------------------------------------------------- статика

it('отдаёт только безопасные файлы из корня и пропускает скрипты, скрытые файлы и выход за корень', function () {
    $root = sys_get_temp_dir() . '/neo_static_' . bin2hex(random_bytes(4));
    mkdir($root . '/css', 0777, true);
    file_put_contents($root . '/css/a.css', 'body{}');
    file_put_contents($root . '/index.php', '<?php');
    file_put_contents($root . '/.env', 'SECRET=1');
    file_put_contents(dirname($root) . '/neo_outside.txt', 'outside');

    $static = new StaticFiles($root);

    expect($static->resolve('/css/a.css'))->toBe(realpath($root . '/css/a.css'));
    expect($static->resolve('/index.php'))->toBeNull();
    expect($static->resolve('/.env'))->toBeNull();
    expect($static->resolve('/../neo_outside.txt'))->toBeNull();
    expect($static->resolve('/%2e%2e/neo_outside.txt'))->toBeNull();
    expect($static->resolve('/css/'))->toBeNull();
    expect($static->resolve('/nope.css'))->toBeNull();

    unlink($root . '/css/a.css');
    unlink($root . '/index.php');
    unlink($root . '/.env');
    rmdir($root . '/css');
    rmdir($root);
    unlink(dirname($root) . '/neo_outside.txt');
});

// ---------------------------------------------------------------- сервер целиком

function socketRoundTrip(StreamLoop $loop, int $port, string $raw, float $wait = 0.5): string
{
    $client = stream_socket_client("tcp://127.0.0.1:$port");
    fwrite($client, $raw);
    stream_set_blocking($client, false);

    $out = '';
    $until = microtime(true) + $wait;

    while (microtime(true) < $until) {
        $loop->tick();
        $chunk = fread($client, 65536);

        if ($chunk !== '' && $chunk !== false) {
            $out .= $chunk;
        }

        if (feof($client)) {
            break;
        }
    }

    fclose($client);

    return $out;
}

it('сокет-сервер отвечает, держит keep-alive, стримит chunked и закрывает по Connection: close', function () {
    $loop = new StreamLoop();
    $server = new SocketServer($loop, function (ParsedRequest $r, Connection $c) {
        if ($r->path === '/stream') {
            $c->startStream(200, ['Content-Type' => 'text/plain']);
            $c->write('hello ');
            $c->write('world');
            $c->end();

            return;
        }

        $c->respond(200, ['Set-Cookie' => ['a=1', 'b=2']], $r->method . ':' . $r->body);
    }, ['port' => 0]);
    $server->listen();
    $port = $server->port();

    $plain = socketRoundTrip($loop, $port, "POST /p HTTP/1.1\r\nHost: t\r\nContent-Length: 2\r\nConnection: close\r\n\r\nhi");
    expect($plain)->toContain('HTTP/1.1 200 OK');
    expect($plain)->toContain("Set-Cookie: a=1\r\nSet-Cookie: b=2");
    expect($plain)->toContain('Content-Length: 7');
    expect($plain)->toContain('Connection: close');
    expect($plain)->toEndWith('POST:hi');

    $stream = socketRoundTrip($loop, $port, "GET /stream HTTP/1.1\r\nHost: t\r\nConnection: close\r\n\r\n");
    expect($stream)->toContain('Transfer-Encoding: chunked');
    expect($stream)->toContain("6\r\nhello \r\n5\r\nworld\r\n0\r\n\r\n");

    $pipelined = socketRoundTrip($loop, $port, "GET /a HTTP/1.1\r\nHost: t\r\n\r\nGET /b HTTP/1.1\r\nHost: t\r\nConnection: close\r\n\r\n");
    expect(substr_count($pipelined, 'HTTP/1.1 200 OK'))->toBe(2);

    $bad = socketRoundTrip($loop, $port, "BAD\r\n\r\n");
    expect($bad)->toContain('400 Bad Request');

    $server->stop();
});

it('сокет-сервер превращает исключение обработчика в 500', function () {
    $loop = new StreamLoop();
    $server = new SocketServer($loop, function () {
        throw new RuntimeException('boom');
    }, ['port' => 0]);
    $server->listen();

    $response = socketRoundTrip($loop, $server->port(), "GET / HTTP/1.1\r\nHost: t\r\nConnection: close\r\n\r\n");

    expect($response)->toContain('500 Internal Server Error');

    $server->stop();
});

// ---------------------------------------------------------------- мост к ядру

it('KernelHandler собирает Request: query, форма, cookie, JSON-тело и серверные переменные', function () {
    $loop = new StreamLoop();
    [$a, $b] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $connection = new Connection($b, $loop, '10.0.0.7', 5555, 1024, function () {});
    $handler = new Neo\Network\Http\Server\Socket\KernelHandler(kernel(Neo\Network\Http\HttpKernel::class), null, null, 'neo.test', 8123);

    $form = new HttpParser();
    $form->feed("POST /submit?a=1&b[]=2 HTTP/1.1\r\nHost: neo.test:8123\r\nCookie: sid=abc%20d; theme=dark\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: 13\r\nX-Token: t\r\n\r\nname=Ivan&x=1");
    $parsed = $form->parse();

    [$request] = $handler->makeRequest($parsed, $connection);

    expect($request->method())->toBe('POST');
    expect($request->query('a'))->toBe('1');
    expect($request->query('b'))->toBe(['2']);
    expect($request->cookie('sid'))->toBe('abc d');
    expect($request->cookie('theme'))->toBe('dark');
    expect($request->header('X-Token'))->toBe('t');
    expect($request->server('REMOTE_ADDR'))->toBe('10.0.0.7');
    expect($request->server('SERVER_PORT'))->toBe(8123);
    expect($request->input('name'))->toBe('Ivan');

    $json = new HttpParser();
    $json->feed("POST /j HTTP/1.1\r\nHost: t\r\nContent-Type: application/json\r\nContent-Length: 13\r\n\r\n{\"ok\":[1,2]}\n");
    [$jsonRequest] = $handler->makeRequest($json->parse(), $connection);

    expect($jsonRequest->getContent())->toBe("{\"ok\":[1,2]}\n");

    fclose($a);
    $connection->close();
});
