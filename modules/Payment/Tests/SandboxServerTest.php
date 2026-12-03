<?php

declare(strict_types=1);

use Modules\Payment\Server\InvoiceStore;
use Modules\Payment\Server\SandboxApp;
use Modules\Payment\Server\WebhookSender;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Presentation\View\View;

/** Журнал доставки вебхуков: тест ждёт в нём запись вместо «покрутить цикл N раз». */
function sandbox_log(?string $line = null): array
{
    static $lines = [];
    if ($line === '') {
        $lines = [];
    } elseif ($line !== null) {
        $lines[] = $line;
    }

    return $lines;
}

function sandbox_app(bool $debug = true, ?StreamLoop $loop = null, ?Closure $render = null): SandboxApp
{
    return new SandboxApp(
        new InvoiceStore(),
        new WebhookSender($loop ?? new StreamLoop(), 'k', static fn (string $line) => sandbox_log($line), 2.0),
        $render ?? static fn (string $view, array $data): string => $view . '|' . ($data['status'] ?? 'none'),
        $debug,
        'http://sandbox.test',
    );
}

function sandbox_create(SandboxApp $app, array $payment = [], array $scenario = []): array
{
    $payload = ['payment' => $payment + ['amount' => 10000, 'currency' => 'UAH']];
    if ($scenario !== []) {
        $payload['scenario'] = $scenario;
    }
    $response = $app->handle('POST', '/api/payments', json_encode($payload));

    return [$response->status, json_decode($response->body, true)];
}

describe('API песочницы', function () {
    it('создаёт платёж в статусе pending со ссылкой на страницу оплаты', function () {
        [$status, $body] = sandbox_create(sandbox_app(), ['reference' => 'o-1']);

        expect($status)->toBe(200);
        expect($body['status'])->toBe('pending');
        expect($body['amount'])->toBe(10000);
        expect($body['payment_url'])->toBe('http://sandbox.test' . '/payment/sandbox/invoice/' . $body['payment_id']);
    });

    it('берёт адрес страницы из Host запроса', function () {
        $app = sandbox_app();
        $response = $app->handle('POST', '/api/payments', json_encode(['payment' => ['amount' => 1]]), '10.0.0.5:9953');

        expect(json_decode($response->body, true)['payment_url'])->toStartWith('http://10.0.0.5:9953/payment/sandbox/invoice/');
    });

    it('проверяет входные данные', function () {
        $app = sandbox_app();

        expect($app->handle('POST', '/api/payments', 'oops')->status)->toBe(400);
        expect($app->handle('POST', '/api/payments', '{}')->status)->toBe(422);
        expect($app->handle('POST', '/api/payments', '{"payment":{"amount":0}}')->status)->toBe(422);
        expect($app->handle('POST', '/api/payments', '{"payment":{"amount":"5"}}')->status)->toBe(422);
        expect($app->handle('GET', '/api/payments', '')->status)->toBe(405);
        expect($app->handle('GET', '/nowhere')->status)->toBe(404);
        expect($app->handle('GET', '/api/payments/unknown')->status)->toBe(404);
    });

    it('отдаёт сценарий: статус, числа, id, http_status, свой ответ', function () {
        $app = sandbox_app();

        [, $body] = sandbox_create($app, [], ['payment_id' => 'test-001', 'fields' => ['amount' => 7, 'failure_reason' => 'x']]);
        expect($body['payment_id'])->toBe('test-001');
        expect($body['amount'])->toBe(7);
        # состояние платежа настоящее, подмена касается только ответа на создание
        expect(json_decode($app->handle('GET', '/api/payments/test-001')->body, true)['amount'])->toBe(10000);

        [, $body] = sandbox_create($app, [], ['status' => 'declined', 'failure_reason' => 'insufficient_funds']);
        expect($body['status'])->toBe('failed');
        expect($body['failure_reason'])->toBe('insufficient_funds');

        [$status, $body] = sandbox_create($app, [], ['http_status' => 503]);
        expect($status)->toBe(503);
        expect($body['error'])->toBe('sandbox_scenario');
        expect($app->handle('GET', '/health')->body)->toContain('"payments":2');

        [$status, $body] = sandbox_create($app, [], ['response' => ['anything' => [1, 2, 3]]]);
        expect($body)->toEqual(['anything' => [1, 2, 3]]);

        [$status] = sandbox_create($app, [], ['response' => 'text']);
        expect($status)->toBe(422);
        [$status] = sandbox_create($app, [], ['status' => 'bogus']);
        expect($status)->toBe(422);
    });

    it('делает полный и частичный возврат только для оплаченного платежа', function () {
        $app = sandbox_app();
        [, $body] = sandbox_create($app);
        $id = $body['payment_id'];

        expect($app->handle('POST', "/api/payments/{$id}/refund", '{}')->status)->toBe(409);

        $app->handle('POST', "/payment/sandbox/invoice/{$id}/pay");

        $partial = json_decode($app->handle('POST', "/api/payments/{$id}/refund", '{"amount":2500}')->body, true);
        expect($partial['status'])->toBe('succeeded');
        expect($partial['final_amount'])->toBe(7500);
        expect($partial['refund_amount'])->toBe(2500);

        expect($app->handle('POST', "/api/payments/{$id}/refund", '{"amount":99999}')->status)->toBe(409);

        $rest = json_decode($app->handle('POST', "/api/payments/{$id}/refund", '')->body, true);
        expect($rest['status'])->toBe('refunded');
        expect($rest['final_amount'])->toBe(0);
    });
});

describe('Страница оплаты', function () {
    it('оплата и отказ меняют статус один раз', function () {
        $app = sandbox_app();
        [, $a] = sandbox_create($app);
        [, $b] = sandbox_create($app);

        $pay = $app->handle('POST', "/payment/sandbox/invoice/{$a['payment_id']}/pay");
        expect($pay->status)->toBe(303);
        expect($pay->headers['Location'])->toBe("/payment/sandbox/invoice/{$a['payment_id']}");
        $app->handle('POST', "/payment/sandbox/invoice/{$a['payment_id']}/decline");
        expect(json_decode($app->handle('GET', "/api/payments/{$a['payment_id']}")->body, true)['status'])->toBe('succeeded');

        $app->handle('POST', "/payment/sandbox/invoice/{$b['payment_id']}/decline");
        $state = json_decode($app->handle('GET', "/api/payments/{$b['payment_id']}")->body, true);
        expect($state['status'])->toBe('failed');
        expect($state['failure_reason'])->toBe('declined_by_user');
    });

    it('показывает страницу только при APP_DEBUG', function () {
        $debug = sandbox_app(true);
        $prod = sandbox_app(false);
        [, $body] = sandbox_create($prod);
        $path = '/payment/sandbox/invoice/' . $body['payment_id'];

        expect($prod->handle('GET', $path)->status)->toBe(404);
        expect($prod->handle('POST', $path . '/pay')->status)->toBe(404);
        expect(json_decode($prod->handle('GET', '/api/payments/' . $body['payment_id'])->body, true)['status'])->toBe('pending');

        [, $body] = sandbox_create($debug);
        $page = $debug->handle('GET', '/payment/sandbox/invoice/' . $body['payment_id']);
        expect($page->status)->toBe(200);
        expect($page->headers['Content-Type'])->toStartWith('text/html');
        expect($debug->handle('GET', '/payment/sandbox/invoice/missing')->status)->toBe(404);
    });

    it('рисует настоящий шаблон: кнопка «Оплатить», экранирование, нет javascript: в ссылке', function () {
        $app = sandbox_app(true, null, static fn (string $view, array $data): string => View::render($view, $data));
        [, $body] = sandbox_create($app, ['description' => '<script>alert(1)</script>', 'redirect_url' => 'javascript:alert(1)']);
        $path = '/payment/sandbox/invoice/' . $body['payment_id'];

        $html = $app->handle('GET', $path)->body;
        expect($html)->toContain('Оплатить 100.00 UAH');
        expect($html)->toContain('Отклонить');
        expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
        expect(str_contains($html, '<script>alert(1)'))->toBeFalse();

        $app->handle('POST', $path . '/pay');
        $html = $app->handle('GET', $path)->body;
        expect($html)->toContain('Оплата прошла успешно');
        expect(str_contains($html, 'javascript:'))->toBeFalse();
        expect(str_contains($html, 'Вернуться в магазин'))->toBeFalse();

        $missing = $app->handle('GET', '/payment/sandbox/invoice/zzz');
        expect($missing->status)->toBe(404);
        expect($missing->body)->toContain('Платёж не найден');
    });
});

describe('Вебхуки песочницы', function () {
    it('отправляет подписанное состояние платежа и фиксирует результат', function () {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
        $port = (int) substr((string) stream_socket_get_name($server, false), strrpos((string) stream_socket_get_name($server, false), ':') + 1);
        $loop = new StreamLoop();
        $app = sandbox_app(true, $loop);

        [, $body] = sandbox_create($app, ['webhook_url' => "http://127.0.0.1:{$port}/payment/webhook/sandbox"]);
        $app->handle('POST', "/payment/sandbox/invoice/{$body['payment_id']}/pay");

        sandbox_log('');
        $received = '';
        $deadline = microtime(true) + 3;
        $client = null;
        while (microtime(true) < $deadline) {
            $loop->tick();
            $client ??= @stream_socket_accept($server, 0) ?: null;
            if ($client !== null) {
                stream_set_blocking($client, false);
                $received .= (string) fread($client, 65536);
                if (str_contains($received, '"payment_id"')) {
                    fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
                    fclose($client);
                    $client = null;
                    break;
                }
            }
        }
        while (sandbox_log() === [] && microtime(true) < $deadline) {
            $loop->tick();
        }

        expect(sandbox_log()[0])->toContain('HTTP 200');
        expect($received)->toStartWith('POST /payment/webhook/sandbox HTTP/1.1');
        preg_match('/\r\n\r\n(.*)$/s', $received, $m);
        preg_match('/X-Sign: (\S+)/', $received, $s);
        expect($s[1])->toBe(base64_encode(hash_hmac('sha256', $m[1], 'k', true)));
        expect(json_decode($m[1], true)['status'])->toBe('succeeded');
        fclose($server);
    });

    it('не блокируется и записывает ошибку, если приложение недоступно', function () {
        $loop = new StreamLoop();
        $app = sandbox_app(true, $loop);

        sandbox_log('');
        [, $body] = sandbox_create($app, ['webhook_url' => 'http://127.0.0.1:1/hook']);
        $started = microtime(true);
        $app->handle('POST', "/payment/sandbox/invoice/{$body['payment_id']}/pay");

        expect(microtime(true) - $started)->toBeLessThan(0.5);

        $deadline = microtime(true) + 3;
        while (sandbox_log() === [] && microtime(true) < $deadline) {
            $loop->tick();
        }
        expect(sandbox_log()[0])->toContain('ошибка');
    });
});
