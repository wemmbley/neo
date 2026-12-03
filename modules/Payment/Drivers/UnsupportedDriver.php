<?php

declare(strict_types=1);

namespace Modules\Payment\Drivers;

use Modules\Payment\Contracts\PaymentDriverContract;
use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\DTO\PaymentResult;
use Modules\Payment\Exceptions\PaymentException;

/** Явная заглушка для провайдеров, реализация которых ещё не добавлена. */
final readonly class UnsupportedDriver implements PaymentDriverContract
{
    public function __construct(private string $name) {}

    public function name(): string
    {
        return $this->name;
    }

    public function pay(PaymentRequest $request): PaymentResult
    {
        throw $this->unsupported();
    }

    public function status(string $paymentId): PaymentResult
    {
        throw $this->unsupported();
    }

    public function refund(string $paymentId, ?int $amount = null): PaymentResult
    {
        throw $this->unsupported();
    }

    public function webhook(string $body, array $headers): PaymentResult
    {
        throw $this->unsupported();
    }

    private function unsupported(): PaymentException
    {
        return new PaymentException("Драйвер платежей '{$this->name}' пока не реализован.");
    }
}
