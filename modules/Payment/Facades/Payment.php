<?php

declare(strict_types=1);

namespace Modules\Payment\Facades;

use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\DTO\PaymentResult;
use Modules\Payment\PaymentManager;

/** Точка входа для приложения: Payment::pay($request), Payment::status($id), Payment::refund($id). */
final class Payment
{
    /** @param array<string, mixed> $options */
    public static function make(int $amount, array $options = []): PaymentRequest
    {
        return self::manager()->make($amount, $options);
    }

    public static function driver(?string $name = null): PaymentDriverProxy
    {
        return new PaymentDriverProxy(self::manager(), $name ?? (string) config('payment.driver', 'sandbox'));
    }

    public static function pay(PaymentRequest $request, ?string $driver = null): PaymentResult
    {
        return self::manager()->pay($request, $driver);
    }

    public static function status(string $paymentId, ?string $driver = null): PaymentResult
    {
        return self::manager()->status($paymentId, $driver);
    }

    public static function refund(string $paymentId, ?int $amount = null, ?string $driver = null): PaymentResult
    {
        return self::manager()->refund($paymentId, $amount, $driver);
    }

    private static function manager(): PaymentManager
    {
        return kernel(PaymentManager::class);
    }
}
