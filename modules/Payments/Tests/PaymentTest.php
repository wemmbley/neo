<?php

declare(strict_types=1);

use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\Drivers\SandboxDriver;
use Modules\Payments\Exceptions\PaymentException;
use Modules\Payments\PaymentManager;

test('PaymentRequest содержит универсальные данные операции, не зависящие от бизнес-модуля', function () {
    $request = new PaymentRequest(
        amount: 12500,
        currency: 'UAH',
        description: 'Membership renewal',
        reference: 'membership-42',
        metadata: ['customer_id' => 42],
    );

    expect($request->toArray())->toMatchArray([
        'amount' => 12500,
        'currency' => 'UAH',
        'description' => 'Membership renewal',
        'reference' => 'membership-42',
        'metadata' => ['customer_id' => 42],
    ]);
});

test('PaymentRequest отклоняет некорректную сумму и валюту', function () {
    expect(fn () => new PaymentRequest(0))->toThrow(InvalidArgumentException::class);
    expect(fn () => new PaymentRequest(100, 'Hryvnia'))->toThrow(InvalidArgumentException::class);
});

test('PaymentManager выбирает Sandbox и оставляет неподдерживаемые драйверы явными заглушками', function () {
    $manager = new PaymentManager(['driver' => 'sandbox']);

    expect($manager->driver())->toBeInstanceOf(SandboxDriver::class);
    expect(fn () => $manager->pay(new PaymentRequest(100), 'fondy'))->toThrow(PaymentException::class);
});

test('PaymentManager применяет валюту и callback URL из конфигурации', function () {
    $manager = new PaymentManager([
        'currency' => 'EUR',
        'redirect_url' => 'https://example.test/return',
        'webhook_url' => 'https://example.test/webhook',
    ]);
    $request = $manager->make(500);

    expect($request->currency)->toBe('EUR');
    expect($request->redirectUrl)->toBe('https://example.test/return');
    expect($request->webhookUrl)->toBe('https://example.test/webhook');
});
