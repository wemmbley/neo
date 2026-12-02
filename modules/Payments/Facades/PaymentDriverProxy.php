<?php

declare(strict_types=1);

namespace Modules\Payments\Facades;

use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;
use Modules\Payments\PaymentManager;

final readonly class PaymentDriverProxy
{
    public function __construct(private PaymentManager $manager, private string $name) {}

    public function pay(PaymentRequest $request): PaymentResult
    {
        return $this->manager->pay($request, $this->name);
    }
}
