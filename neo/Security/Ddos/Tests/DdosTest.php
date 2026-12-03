<?php

declare(strict_types=1);

use Neo\Network\Http\Server\Socket\HttpParser;
use Neo\Network\Http\Server\SwooleServer;
use Neo\Security\Ddos\Captcha;
use Neo\Security\Ddos\CostTable;
use Neo\Security\Ddos\Gate;
use Neo\Security\Ddos\GateRequest;
use Neo\Security\Ddos\Mode;
use Neo\Security\Ddos\PassToken;
use Neo\Security\Ddos\Settings;
use Neo\Security\Ddos\SettingsSource;
use Neo\Security\Ddos\Store\FileStore;
use Neo\Security\Ddos\Store\MemoryStore;
use Neo\Security\Ddos\Store\SwooleTableStore;

/** Окружение теста: временный .env, управляемые часы, гейт. */
function ddos_env(string $env, ?Closure $store = null): object
{
    $dir = sys_get_temp_dir() . '/neo-ddos-' . bin2hex(random_bytes(4));
    mkdir($dir, 0775, true);
    file_put_contents($dir . '/.env', $env);

    $o = new stdClass();
    $o->dir = $dir;
    $o->now = 1_800_000_000;
    $clock = static function () use ($o): int { return $o->now; };
    $o->source = new SettingsSource($dir . '/.env', $dir . '/state', 1, []);
    $o->gate = new Gate($o->source, $store ? $store($clock, $dir) : new MemoryStore(10_000, $clock), null, $clock);
    $o->set = static function (string $env) use ($o): void { file_put_contents($o->dir . '/.env', $env); $o->now++; };
    $o->get = static fn (string $path, string $ip = '203.0.113.7', array $cookies = [], string $query = '', array $headers = []): ?object => $o->gate->handle(new GateRequest('GET', $path, $query, $ip, $headers + ['accept' => 'text/html'], $cookies));

    return $o;
}

function ddos_solve(object $e, string $ip, string $return = '/'): array
{
    $page = $e->gate->handle(new GateRequest('GET', '/__shield/captcha', 'r=' . rawurlencode($return), $ip));
    preg_match('/name="c" value="([^"]+)"/', $page->body, $m);
    $s = $e->gate->settings();
    $answer = Captcha::answer($m[1], $ip, $s->secret, $s->captchaLength);
    $done = $e->gate->handle(new GateRequest('POST', '/__shield/verify', '', $ip, [], [], ['c' => $m[1], 'a' => strtolower($answer), 'r' => $return]));
    $cookies = [];

    foreach ($done->cookies as $c) {
        $cookies[$c['name']] = $c['value'];
    }

    return [$done, $cookies, $m[1], $answer];
}

describe('режимы', function () {
    it('none ничего не трогает', function () {
        $e = ddos_env("DDOS_EMERGENCY=none\nAPP_KEY=k\n");

        expect(($e->get)('/catalog'))->toBeNull();
        expect($e->source->settings()->mode)->toBe(Mode::None);
    });

    it('опечатка не выключает защиту, а явное off выключает', function () {
        expect(Mode::parse('critial'))->toBe(Mode::Warning);
        expect(Mode::parse('off'))->toBe(Mode::None);
        expect(Mode::parse(''))->toBe(Mode::None);
        expect(Mode::parse('"critical"'))->toBe(Mode::Critical);
    });

    it('critical: временный редирект на капчу без кэширования', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\n");
        $r = ($e->get)('/catalog/item', '203.0.113.7', [], 'a=1&b=2');

        expect($r->status)->toBe(307);
        expect($r->headers['Location'])->toBe('/__shield/captcha?r=' . rawurlencode('/catalog/item?a=1&b=2'));
        expect($r->headers['Cache-Control'])->toContain('no-store');
    });

    it('critical: POST получает 303, а скрипт (JSON) машинный отказ', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\n");

        expect($e->gate->handle(new GateRequest('POST', '/form', '', '203.0.113.7', ['accept' => 'text/html']))->status)->toBe(303);

        $api = ($e->get)('/api/x', '203.0.113.7', [], '', ['accept' => 'application/json']);
        expect($api->status)->toBe(403);
        expect($api->headers['X-Shield'])->toBe('captcha');
    });

    it('редирект настраивается, неизвестный код заменяется на 307', function () {
        expect(Settings::fromEnv(['DDOS_REDIRECT_STATUS' => '308'])->redirectStatus)->toBe(308);
        expect(Settings::fromEnv(['DDOS_REDIRECT_STATUS' => '200'])->redirectStatus)->toBe(307);
    });

    it('режим меняется правкой .env без перезапуска, а флаг для nginx следует за ним', function () {
        $e = ddos_env("DDOS_EMERGENCY=none\nAPP_KEY=k\n");
        expect(($e->get)('/'))->toBeNull();
        expect(is_file($e->dir . '/state/critical.flag'))->toBeFalse();

        ($e->set)("DDOS_EMERGENCY=critical\nAPP_KEY=k\n");
        expect(($e->get)('/')->status)->toBe(307);
        expect(is_file($e->dir . '/state/critical.flag'))->toBeTrue();

        ($e->set)("DDOS_EMERGENCY=none # отбой\nAPP_KEY=k\n");
        expect(($e->get)('/'))->toBeNull();
        expect(is_file($e->dir . '/state/critical.flag'))->toBeFalse();
    });

    it('исключения (вебхуки, ACME, robots) проходят даже в critical', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\nDDOS_EXCEPT=webhooks/*\n");

        expect(($e->get)('/webhooks/mono'))->toBeNull();
        expect(($e->get)('/.well-known/acme-challenge/x'))->toBeNull();
        expect(($e->get)('/robots.txt'))->toBeNull();
        expect(($e->get)('/webhooksX'))->not->toBeNull();
        expect(($e->get)('/payment/webhook/mono'))->toBeNull(); # вебхуки модуля Payment всегда исключены
    });
});

describe('капча и пропуск', function () {
    it('верный ответ выдаёт пропуск, после него сайт открыт', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\n");
        [$done, $cookies] = ddos_solve($e, '203.0.113.7', '/catalog?x=1');

        expect($done->status)->toBe(303);
        expect($done->headers['Location'])->toBe('/catalog?x=1');
        expect(($e->get)('/catalog', '203.0.113.7', $cookies))->toBeNull();
    });

    it('пропуск привязан к IP и ограничен по времени', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\nDDOS_PASS_TTL=300\n");
        [, $cookies] = ddos_solve($e, '203.0.113.7');

        expect(($e->get)('/', '198.51.100.9', $cookies)->status)->toBe(307);

        $e->now += 301;
        expect(($e->get)('/', '203.0.113.7', $cookies)->status)->toBe(307);
    });

    it('подделанный пропуск и чужой секрет не проходят', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\n");
        $exp = (string) ($e->now + 1000);

        expect(($e->get)('/', '203.0.113.7', ['neo_ps' => PassToken::sign('203.0.113.7', (int) $exp, 'wrong'), 'neo_pe' => $exp])->status)->toBe(307);
        expect(($e->get)('/', '203.0.113.7', ['neo_ps' => 'x', 'neo_pe' => $exp])->status)->toBe(307);
    });

    it('подпись совпадает с формулой nginx secure_link', function () {
        $expected = rtrim(strtr(base64_encode(md5('1900000000' . '203.0.113.7' . ' ' . 'S3cret', true)), '+/', '-_'), '=');

        expect(PassToken::sign('203.0.113.7', 1900000000, 'S3cret'))->toBe($expected);
    });

    it('капча привязана к IP: решение для чужого адреса не подходит', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\n");
        $s = $e->gate->settings();
        $token = Captcha::issue('203.0.113.7', $e->now, $s->secret, $s->captchaTtl);
        $answer = Captcha::answer($token, '203.0.113.7', $s->secret, 4);

        expect(Captcha::verify($token, $answer, '203.0.113.7', $s->secret, $e->now, $s->captchaTtl, 4))->toBeTrue();
        expect(Captcha::verify($token, $answer, '198.51.100.9', $s->secret, $e->now, $s->captchaTtl, 4))->toBeFalse();
        expect(Captcha::verify($token, $answer, '203.0.113.7', $s->secret, $e->now + 999, $s->captchaTtl, 4))->toBeFalse();
    });

    it('токен с продлённым сроком отвергается', function () {
        expect(Captcha::wellFormed('0123456789abcdef.' . (1_800_000_000 + 999_999), 1_800_000_000, 180))->toBeFalse();
        expect(Captcha::wellFormed('zz.1800000100', 1_800_000_000, 180))->toBeFalse();
    });

    it('после N неверных ответов подбор блокируется', function () {
        $e = ddos_env("DDOS_EMERGENCY=critical\nAPP_KEY=k\nDDOS_CAPTCHA_MAX_FAILS=3\n");
        $s = $e->gate->settings();
        $token = Captcha::issue('203.0.113.7', $e->now, $s->secret, $s->captchaTtl);
        $wrong = static fn () => $e->gate->handle(new GateRequest('POST', '/__shield/verify', '', '203.0.113.7', [], [], ['c' => $token, 'a' => 'AAAA']));

        $wrong(); $wrong(); $wrong();
        expect($wrong()->status)->toBe(429);
    });

    it('возврат только на свой путь (open redirect, расщепление заголовка)', function () {
        foreach (['//evil.com', '/\\evil.com', 'https://evil.com', "/a\r\nSet-Cookie: x=1", '/__shield/captcha', '', '/путь'] as $bad) {
            expect(Gate::safeReturn($bad))->toBe('/');
        }

        expect(Gate::safeReturn('/catalog?a=1&b=%D0%B0'))->toBe('/catalog?a=1&b=%D0%B0');
    });

    it('картинка SVG детерминирована и не содержит ответ текстом лишнего', function () {
        $svg = Captcha::svg('0123456789abcdef.1800000100', '203.0.113.7', 'k', 4);

        expect($svg)->toStartWith('<svg');
        expect(Captcha::svg('0123456789abcdef.1800000100', '203.0.113.7', 'k', 4))->toBe($svg);
        expect(substr_count($svg, '<text'))->toBe(4);
    });

    it('страница капчи: если режим выключен, застрявшего возвращаем назад', function () {
        $e = ddos_env("DDOS_EMERGENCY=none\nAPP_KEY=k\n");
        $r = ($e->get)('/__shield/captcha', '203.0.113.7', [], 'r=%2Fcatalog');

        expect($r->status)->toBe(303);
        expect($r->headers['Location'])->toBe('/catalog');
    });
});

describe('warning: детектор по стоимости', function () {
    it('стоимость запросов', function () {
        $s = Settings::fromEnv(['DDOS_COSTS' => 'special/*=9']);

        expect(CostTable::classify('GET', '/app.css', $s))->toBe([1, false]);
        expect(CostTable::classify('GET', '/about', $s))->toBe([2, false]);
        expect(CostTable::classify('GET', '/catalog/search', $s))->toBe([5, true]);
        expect(CostTable::classify('GET', '/admin/reports/q3', $s))->toBe([20, true]);
        expect(CostTable::classify('POST', '/login', $s))->toBe([3, false]);
        expect(CostTable::classify('GET', '/special/a/b', $s))->toBe([9, true]);
    });

    it('обычный человек не попадает под ограничение', function () {
        $e = ddos_env("DDOS_EMERGENCY=warning\nAPP_KEY=k\n");

        for ($i = 0; $i < 40; $i++) {
            $e->now += 3;
            expect(($e->get)('/about', '203.0.113.7'))->toBeNull();
        }
    });

    it('частое обновление тяжёлой страницы помечает IP и отправляет на капчу, затем каждый N-й запрос', function () {
        $e = ddos_env("DDOS_EMERGENCY=warning\nAPP_KEY=k\nDDOS_LIMIT_COST=40\nDDOS_CHALLENGE_EVERY=5\n");
        $log = [];

        for ($i = 0; $i < 20; $i++) {
            $r = ($e->get)('/reports/year', '203.0.113.7');
            $log[] = $r?->status ?? 0;
        }

        # 20 за запрос: порог 40 на втором; капча на 2-м, 7-м, 12-м, 17-м
        expect($log)->toBe([0, 307, 0, 0, 0, 0, 307, 0, 0, 0, 0, 307, 0, 0, 0, 0, 307, 0, 0, 0]);
    });

    it('чужой IP не страдает, пометка живёт 24 часа', function () {
        $e = ddos_env("DDOS_EMERGENCY=warning\nAPP_KEY=k\nDDOS_LIMIT_COST=25\n");
        ($e->get)('/reports/a', '203.0.113.7');
        ($e->get)('/reports/b', '203.0.113.7');

        expect(($e->get)('/about', '198.51.100.9'))->toBeNull();

        $statuses = static function () use ($e): array {
            $r = [];

            for ($i = 0; $i < 10; $i++) {
                $r[] = ($e->get)('/about', '203.0.113.7')?->status ?? 0;
            }

            return $r;
        };

        $e->now += 86_000; # пометка ещё действует: в десяти запросах капча появится
        expect(in_array(307, $statuses(), true))->toBeTrue();

        $e->now += 1_000; # 24 часа прошли
        expect($statuses())->toBe(array_fill(0, 10, 0));
    });

    it('медленные запросы дороже: finish() добавляет стоимость', function () {
        $e = ddos_env("DDOS_EMERGENCY=warning\nAPP_KEY=k\nDDOS_LIMIT_COST=30\nDDOS_SLOW_MS=100\n");
        $r = new GateRequest('GET', '/about', '', '203.0.113.7');

        $e->gate->handle($r);
        $e->gate->finish($r, 5000.0); # +50 к стоимости

        expect($e->gate->handle($r))->not->toBeNull();
    });
});

describe('IP клиента и замок источника', function () {
    it('X-Forwarded-For верим только от доверенного прокси, берём первый чужой справа', function () {
        $e = ddos_env("APP_KEY=k\nTRUSTED_PROXIES=127.0.0.1,10.0.0.0/8\n");

        expect($e->gate->clientIp(new GateRequest('GET', '/', '', '127.0.0.1', ['x-forwarded-for' => '1.1.1.1, 9.9.9.9, 10.1.1.1'])))->toBe('9.9.9.9');
        expect($e->gate->clientIp(new GateRequest('GET', '/', '', '8.8.8.8', ['x-forwarded-for' => '9.9.9.9'])))->toBe('8.8.8.8');
        expect($e->gate->clientIp(new GateRequest('GET', '/', '', '127.0.0.1', ['x-forwarded-for' => '1.1.1.1, unknown'])))->toBe('127.0.0.1');
        expect($e->gate->clientIp(new GateRequest('GET', '/', '', '127.0.0.1', ['cf-connecting-ip' => '2001:DB8::1'])))->toBe('2001:db8::1');
    });

    it('DDOS_ALLOW_PEERS=cloudflare закрывает источник от всех остальных', function () {
        $e = ddos_env("DDOS_ALLOW_PEERS=cloudflare,loopback\n");

        expect($e->gate->handle(new GateRequest('GET', '/', '', '198.51.100.5'))->status)->toBe(403);
        expect($e->gate->handle(new GateRequest('GET', '/', '', '173.245.48.10')))->toBeNull();
        expect($e->gate->handle(new GateRequest('GET', '/', '', '2606:4700::1')))->toBeNull();
        expect($e->gate->handle(new GateRequest('GET', '/', '', '127.0.0.1')))->toBeNull();
    });
});

describe('хранилища', function () {
    it('FileStore: счётчик, срок жизни, forget', function () {
        $o = new stdClass();
        $o->now = 1000;
        $store = new FileStore(sys_get_temp_dir() . '/neo-ddos-fs-' . bin2hex(random_bytes(3)), 100, static fn () => $o->now);
        $inc = static fn (array $r): array => [($r[0] ?? 0) + 1];

        $store->update('a', $inc, 10);
        expect($store->update('a', $inc, 10))->toBe([2]);

        $o->now += 11;
        expect($store->get('a'))->toBe([]);

        $store->update('b', $inc, 10);
        $store->forget('b');
        expect($store->get('b'))->toBe([]);
    });

    it('FileStore не растёт бесконечно', function () {
        $dir = sys_get_temp_dir() . '/neo-ddos-fs-' . bin2hex(random_bytes(3));
        $store = new FileStore($dir, 10, static fn () => 1000);

        for ($i = 0; $i < 2000; $i++) {
            $store->update('ip' . $i, static fn (array $r): array => [1], 60);
        }

        $rows = 0;
        foreach (glob($dir . '/state-*.json') as $f) {
            $rows += count(json_decode(file_get_contents($f), true));
        }

        expect($rows)->toBeLessThan(64 * 10 + 1);
    });

    it('MemoryStore вытесняет старое при переполнении', function () {
        $store = new MemoryStore(100, static fn () => 1000);

        for ($i = 0; $i < 1000; $i++) {
            $store->update('k' . $i, static fn (array $r): array => [1], 60);
        }

        expect($store->count())->toBeLessThan(101);
    });

    it('SwooleTableStore работает поверх Table-подобного объекта', function () {
        $table = new class {
            public array $rows = [];
            public function set(string $k, array $v): bool { $this->rows[$k] = $v; return true; }
            public function get(string $k): array|false { return $this->rows[$k] ?? false; }
            public function del(string $k): bool { unset($this->rows[$k]); return true; }
        };
        $store = SwooleTableStore::wrap($table);
        $inc = static fn (array $r): array => [($r[0] ?? 0) + 1, 7];

        $store->update('w:1.2.3.4', $inc, 60);

        expect($store->update('w:1.2.3.4', $inc, 60))->toBe([2, 7]);
        $store->forget('w:1.2.3.4');
        expect($store->get('w:1.2.3.4'))->toBe([]);
    });
});

describe('исправленные уязвимости HTTP-слоя', function () {
    it('заголовок с подчёркиванием не подменяет X-Forwarded-For', function () {
        $p = new HttpParser();
        $p->feed("GET / HTTP/1.1\r\nHost: t\r\nX-Forwarded-For: 1.1.1.1\r\nX_Forwarded_For: 9.9.9.9\r\n\r\n");
        $r = $p->parse();

        expect($r->header('x-forwarded-for'))->toBe('1.1.1.1');
        expect($r->header('x_forwarded_for'))->toBeNull();
    });

    it('бесконечные трейлеры chunked не раздувают буфер', function () {
        $p = new HttpParser();
        $p->feed("POST / HTTP/1.1\r\nHost: t\r\nTransfer-Encoding: chunked\r\n\r\n0\r\n" . str_repeat("X: y\r\n", 3000));

        expect($p->parse())->toBe(400);
    });

    it('Swoole: гейт получает заголовки без «_» и адрес соединения', function () {
        $in = (object) [
            'server' => ['request_method' => 'get', 'request_uri' => '/a/b', 'query_string' => 'x=1', 'remote_addr' => '203.0.113.7'],
            'header' => ['x-forwarded-for' => '1.1.1.1', 'x_forwarded_for' => '9.9.9.9'],
            'cookie' => ['neo_ps' => 'a'],
            'post' => null,
        ];
        $r = SwooleServer::gateRequest($in, false);

        expect($r->method)->toBe('GET');
        expect($r->path)->toBe('/a/b');
        expect($r->query)->toBe('x=1');
        expect($r->headers)->toBe(['x-forwarded-for' => '1.1.1.1']);
        expect($r->peer)->toBe('203.0.113.7');
    });
});
