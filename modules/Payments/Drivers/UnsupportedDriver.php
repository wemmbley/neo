<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use Modules\Payments\Contracts\PaymentDriverContract;
use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;
use Modules\Payments\Exceptions\PaymentException;

/** Явная заглушка для провайдеров, реализация которых ещё не добавлена. */
final readonly class UnsupportedDriver implements PaymentDriverContract
{
    public function __construct(private string $name) {}

    public function pay(PaymentRequest $request): PaymentResult
    {
        throw new PaymentException("Драйвер платежей '{$this->name}' пока не реализован.");
    }
}
