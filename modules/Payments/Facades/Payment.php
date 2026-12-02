<?php

declare(strict_types=1);

namespace Modules\Payments\Facades;

use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;
use Modules\Payments\PaymentManager;

/** Удобная точка входа для приложения: Payment::pay($request). */
final class Payment
{
    /** @param array<string, mixed> $options */
    public static function make(int $amount, array $options = []): PaymentRequest
    {
        return kernel(PaymentManager::class)->make($amount, $options);
    }

    public static function driver(?string $name = null): PaymentDriverProxy
    {
        return new PaymentDriverProxy(kernel(PaymentManager::class), $name ?? (string) config('payments.driver', 'sandbox'));
    }

    public static function pay(PaymentRequest $request, ?string $driver = null): PaymentResult
    {
        return kernel(PaymentManager::class)->pay($request, $driver);
    }
}
