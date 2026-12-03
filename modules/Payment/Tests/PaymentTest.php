<?php

declare(strict_types=1);

use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\Drivers\MonoDriver;
use Modules\Payment\Drivers\SandboxDriver;
use Modules\Payment\Enums\PaymentStatus;
use Modules\Payment\Exceptions\InvalidWebhookException;
use Modules\Payment\Exceptions\PaymentException;
use Modules\Payment\Exceptions\UnknownDriverException;
use Modules\Payment\PaymentManager;
use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Network\Http\Client\Factory;
use Neo\Network\Http\Client\Transport\CurlTransport;

function payment_reply(array $body, int $status = 200)
{
    return (new Factory(new CurlTransport()))->response($body, $status);
}

function payment_http(array $stubs): Factory
{
    $http = new Factory(new CurlTransport());
    $http->fake($stubs)->preventStrayRequests();

    return $http;
}

/** @return array{0: string, 1: string} [приватный ключ, base64(PEM публичного)] как у Monobank */
function payment_keypair(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($key, $private);

    return [$private, base64_encode(openssl_pkey_get_details($key)['key'])];
}

function payment_sign(string $private, string $body): string
{
    openssl_sign($body, $signature, $private, OPENSSL_ALGO_SHA256);

    return base64_encode($signature);
}

describe('PaymentRequest и PaymentManager', function () {
    it('хранит универсальные данные операции', function () {
        $request = new PaymentRequest(12500, 'UAH', 'Membership renewal', reference: 'membership-42', metadata: ['customer_id' => 42]);
        $array = $request->toArray();

        expect($array['amount'])->toBe(12500);
        expect($array['reference'])->toBe('membership-42');
        expect($array['metadata'])->toEqual(['customer_id' => 42]);
    });

    it('отклоняет некорректную сумму и валюту', function () {
        expect(fn () => new PaymentRequest(0))->toThrow(InvalidArgumentException::class);
        expect(fn () => new PaymentRequest(100, 'Hryvnia'))->toThrow(InvalidArgumentException::class);
    });

    it('применяет валюту и callback URL из конфигурации', function () {
        $manager = new PaymentManager(['currency' => 'EUR', 'redirect_url' => 'https://e.test/r', 'webhook_url' => 'https://e.test/w'], payment_http([]));
        $request = $manager->make(500);

        expect($request->currency)->toBe('EUR');
        expect($request->redirectUrl)->toBe('https://e.test/r');
        expect($request->webhookUrl)->toBe('https://e.test/w');
    });

    it('выбирает драйвер, помнит его и умеет extend()', function () {
        $manager = new PaymentManager(['driver' => 'sandbox'], payment_http([]));

        expect($manager->driver())->toBeInstanceOf(SandboxDriver::class);
        expect($manager->driver('mono'))->toBeInstanceOf(MonoDriver::class);
        expect($manager->driver('mono') === $manager->driver('mono'))->toBeTrue();
        expect(fn () => $manager->pay(new PaymentRequest(100), 'fondy'))->toThrow(PaymentException::class, 'не реализован');
        expect(fn () => $manager->driver('paypal'))->toThrow(UnknownDriverException::class);

        $manager->extend('custom', fn (array $config) => new SandboxDriver($config, payment_http([])));
        expect($manager->driver('custom'))->toBeInstanceOf(SandboxDriver::class);
    });

    it('публикует payment.created после pay()', function () {
        $events = new Dispatcher();
        $seen = [];
        $events->listen('payment.created', function (PaymentRequest $request, $result) use (&$seen) {
            $seen[] = $result->paymentId;
        });

        $http = payment_http(['api.monobank.ua/api/merchant/invoice/create' => payment_reply(['invoiceId' => 'inv1', 'pageUrl' => 'https://pay.test/inv1'])]);
        $manager = new PaymentManager(['mono' => ['token' => 't']], $http, $events);
        $manager->pay(new PaymentRequest(100), 'mono');

        expect($seen)->toEqual(['inv1']);
    });
});

describe('PaymentStatus', function () {
    it('сводит статусы Monobank к своим', function () {
        expect(PaymentStatus::fromMono('created'))->toBe(PaymentStatus::Pending);
        expect(PaymentStatus::fromMono('processing'))->toBe(PaymentStatus::Pending);
        expect(PaymentStatus::fromMono('success'))->toBe(PaymentStatus::Succeeded);
        expect(PaymentStatus::fromMono('failure'))->toBe(PaymentStatus::Failed);
        expect(PaymentStatus::fromMono('reversed'))->toBe(PaymentStatus::Refunded);
        expect(PaymentStatus::fromMono('expired'))->toBe(PaymentStatus::Expired);
        expect(fn () => PaymentStatus::fromMono('weird'))->toThrow(PaymentException::class);
    });

    it('различает финальные статусы', function () {
        expect(PaymentStatus::Pending->isFinal())->toBeFalse();
        expect(PaymentStatus::Hold->isFinal())->toBeFalse();
        expect(PaymentStatus::Succeeded->isFinal())->toBeTrue();
        expect(PaymentStatus::Succeeded->isPaid())->toBeTrue();
        expect(PaymentStatus::Failed->isPaid())->toBeFalse();
    });

    it('понимает синонимы песочницы', function () {
        expect(PaymentStatus::fromLoose('declined'))->toBe(PaymentStatus::Failed);
        expect(PaymentStatus::fromLoose('SUCCESS'))->toBe(PaymentStatus::Succeeded);
        expect(fn () => PaymentStatus::fromLoose('???'))->toThrow(PaymentException::class);
    });
});

describe('MonoDriver', function () {
    it('создаёт инвойс только из разрешённых полей', function () {
        $http = payment_http(['api.monobank.ua/api/merchant/invoice/create' => payment_reply(['invoiceId' => 'inv1', 'pageUrl' => 'https://pay.monobank.ua/inv1'])]);
        $driver = new MonoDriver(['token' => 'secret'], $http);

        $request = new PaymentRequest(
            12500, 'UAH', 'Order 7', 'https://shop.test/back', 'https://shop.test/hook', 'order-7',
            ['sandbox' => ['status' => 'succeeded', 'response' => ['x' => 1]], 'customer_id' => 5],
        );
        $result = $driver->pay($request);

        expect($result->paymentId)->toBe('inv1');
        expect($result->paymentUrl)->toBe('https://pay.monobank.ua/inv1');
        expect($result->status)->toBe(PaymentStatus::Pending);

        $http->assertSent(function ($sent) {
            $body = $sent->data();
            $keys = array_keys($body);
            sort($keys);

            return $sent->method === 'POST'
                && $sent->header('X-Token') === 'secret'
                && $keys === ['amount', 'ccy', 'merchantPaymInfo', 'redirectUrl', 'webHookUrl']
                && $body['ccy'] === 980
                && $body['amount'] === 12500
                && $body['merchantPaymInfo'] === ['reference' => 'order-7', 'destination' => 'Order 7']
                && !str_contains(json_encode($body), 'sandbox')
                && !str_contains(json_encode($body), 'customer_id');
        });
    });

    it('требует токен и известную валюту', function () {
        $driver = new MonoDriver([], payment_http([]));
        expect(fn () => $driver->pay(new PaymentRequest(100)))->toThrow(PaymentException::class, 'PAYMENT_TOKEN');

        $driver = new MonoDriver(['token' => 't'], payment_http([]));
        expect(fn () => $driver->pay(new PaymentRequest(100, 'PLN')))->toThrow(PaymentException::class, 'не поддерживается');
    });

    it('превращает ошибку API в PaymentException', function () {
        $http = payment_http(['*' => payment_reply(['errCode' => 'BAD_REQUEST', 'errText' => 'invalid amount'], 400)]);
        $driver = new MonoDriver(['token' => 't'], $http);

        expect(fn () => $driver->pay(new PaymentRequest(100)))->toThrow(PaymentException::class, 'HTTP 400 — invalid amount');
    });

    it('читает статус инвойса', function () {
        $http = payment_http(['api.monobank.ua/api/merchant/invoice/status*' => payment_reply([
            'invoiceId' => 'inv1', 'status' => 'success', 'amount' => 12500, 'finalAmount' => 12500, 'ccy' => 980,
            'reference' => 'order-7', 'modifiedDate' => '2026-12-02T10:00:00Z',
        ])]);
        $result = (new MonoDriver(['token' => 't'], $http))->status('inv1');

        expect($result->status)->toBe(PaymentStatus::Succeeded);
        expect($result->isPaid())->toBeTrue();
        expect($result->amount)->toBe(12500);
        expect($result->currency)->toBe('UAH');
        expect($result->reference)->toBe('order-7');
        expect($result->modifiedAt->format('H:i'))->toBe('10:00');
        $http->assertSent(fn ($sent) => str_contains($sent->url, 'invoiceId=inv1'));
    });

    it('делает возврат и нормализует его статус', function () {
        $http = payment_http(['api.monobank.ua/api/merchant/invoice/cancel' => payment_reply(['status' => 'processing', 'modifiedDate' => '2026-12-02T10:00:00Z'])]);
        $driver = new MonoDriver(['token' => 't'], $http);

        expect($driver->refund('inv1', 500)->status)->toBe(PaymentStatus::Pending);
        $http->assertSent(fn ($sent) => $sent->data() === ['invoiceId' => 'inv1', 'amount' => 500]);
        expect(fn () => $driver->refund('inv1', 0))->toThrow(PaymentException::class);
    });

    it('принимает вебхук с верной ECDSA-подписью и отвергает чужую', function () {
        [$private, $publicBase64] = payment_keypair();
        $http = payment_http(['api.monobank.ua/api/merchant/pubkey' => payment_reply(['key' => $publicBase64])]);
        $driver = new MonoDriver(['token' => 't'], $http);

        $body = json_encode(['invoiceId' => 'inv1', 'status' => 'success', 'amount' => 100, 'ccy' => 980, 'modifiedDate' => '2026-12-02T10:00:00Z']);
        $result = $driver->webhook($body, ['X-Sign' => payment_sign($private, $body)]);

        expect($result->paymentId)->toBe('inv1');
        expect($result->status)->toBe(PaymentStatus::Succeeded);

        # тело подменили после подписи
        $forged = str_replace('"success"', '"failure"', $body);
        expect(fn () => $driver->webhook($forged, ['x-sign' => payment_sign($private, $body)]))->toThrow(InvalidWebhookException::class);

        # подпись чужим ключом
        [$other] = payment_keypair();
        expect(fn () => $driver->webhook($body, ['X-Sign' => payment_sign($other, $body)]))->toThrow(InvalidWebhookException::class);

        expect(fn () => $driver->webhook($body, []))->toThrow(InvalidWebhookException::class, 'X-Sign');
        expect(fn () => $driver->webhook($body, ['X-Sign' => '***']))->toThrow(InvalidWebhookException::class);
    });

    it('не долбит API Monobank ключом при потоке поддельных вебхуков', function () {
        [, $publicBase64] = payment_keypair();
        $http = payment_http(['api.monobank.ua/api/merchant/pubkey' => payment_reply(['key' => $publicBase64])]);
        $driver = new MonoDriver(['token' => 't'], $http);

        for ($i = 0; $i < 5; $i++) {
            try {
                $driver->webhook('{}', ['X-Sign' => base64_encode('bad')]);
            } catch (InvalidWebhookException) {
            }
        }

        $http->assertSentCount(1);
    });
});

describe('SandboxDriver', function () {
    $config = ['url' => 'http://127.0.0.1:9953', 'enabled' => true, 'secret' => 'k'];

    it('отправляет сценарий только на песочницу и убирает его из payment', function () use ($config) {
        $http = payment_http(['127.0.0.1:9953/api/payments' => payment_reply(['payment_id' => 'sbx_1', 'status' => 'pending', 'payment_url' => 'http://x/p', 'amount' => 100])]);
        $driver = new SandboxDriver($config, $http);

        $result = $driver->pay(new PaymentRequest(100, metadata: ['sandbox' => ['status' => 'declined'], 'a' => 1]));

        expect($result->paymentId)->toBe('sbx_1');
        $http->assertSent(function ($sent) {
            $body = $sent->data();

            return $body['scenario'] === ['status' => 'declined']
                && $body['payment']['metadata'] === ['a' => 1];
        });
    });

    it('не работает без APP_DEBUG', function () {
        $driver = new SandboxDriver(['enabled' => false], payment_http([]));

        expect(fn () => $driver->pay(new PaymentRequest(100)))->toThrow(PaymentException::class, 'APP_DEBUG');
        expect(fn () => $driver->webhook('{}', []))->toThrow(PaymentException::class, 'APP_DEBUG');
    });

    it('сообщает, что песочница не запущена', function () use ($config) {
        $http = new Factory(new CurlTransport());
        $driver = new SandboxDriver(['url' => 'http://127.0.0.1:1', 'enabled' => true, 'timeout' => 1], $http);

        expect(fn () => $driver->pay(new PaymentRequest(100)))->toThrow(PaymentException::class, 'serve:payment-sandbox');
    });

    it('проверяет HMAC-подпись вебхука', function () use ($config) {
        $driver = new SandboxDriver($config, payment_http([]));
        $body = json_encode(['payment_id' => 'sbx_1', 'status' => 'succeeded', 'amount' => 100]);
        $sign = base64_encode(hash_hmac('sha256', $body, 'k', true));

        expect($driver->webhook($body, ['X-Sign' => $sign])->status)->toBe(PaymentStatus::Succeeded);
        expect(fn () => $driver->webhook($body, ['X-Sign' => 'nope']))->toThrow(InvalidWebhookException::class);
        expect(fn () => $driver->webhook($body . ' ', ['X-Sign' => $sign]))->toThrow(InvalidWebhookException::class);
    });
});
