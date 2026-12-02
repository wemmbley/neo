<?php

declare(strict_types=1);

namespace Modules\Payments\Contracts;

use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;

/** Единый контракт платёжного провайдера Neo. */
interface PaymentDriverContract
{
    public function pay(PaymentRequest $request): PaymentResult;
}
