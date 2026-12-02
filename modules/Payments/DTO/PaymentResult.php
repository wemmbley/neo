<?php

declare(strict_types=1);

namespace Modules\Payments\DTO;

/** Нормализованный результат создания платежа. */
final readonly class PaymentResult implements \JsonSerializable
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public string $driver,
        public string $status,
        public ?string $paymentId = null,
        public ?string $paymentUrl = null,
        public array $raw = [],
    ) {}

    public function jsonSerialize(): array
    {
        return [
            'driver' => $this->driver,
            'status' => $this->status,
            'payment_id' => $this->paymentId,
            'payment_url' => $this->paymentUrl,
            'raw' => $this->raw,
        ];
    }
}
