<?php

declare(strict_types=1);

namespace Modules\Payment\Facades;

use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\DTO\PaymentResult;
use Modules\Payment\PaymentManager;

/** Операции одного драйвера через менеджер, чтобы события срабатывали так же, как у Payment::pay(). */
final readonly class PaymentDriverProxy
{
    public function __construct(private PaymentManager $manager, private string $name) {}

    public function pay(PaymentRequest $request): PaymentResult
    {
        return $this->manager->pay($request, $this->name);
    }

    public function status(string $paymentId): PaymentResult
    {
        return $this->manager->status($paymentId, $this->name);
    }

    public function refund(string $paymentId, ?int $amount = null): PaymentResult
    {
        return $this->manager->refund($paymentId, $amount, $this->name);
    }
}
