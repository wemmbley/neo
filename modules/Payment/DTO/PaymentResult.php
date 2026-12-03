<?php

declare(strict_types=1);

namespace Modules\Payment\DTO;

use DateTimeImmutable;
use DateTimeInterface;
use JsonSerializable;
use Modules\Payment\Enums\PaymentStatus;

/**
 * Нормализованное состояние платежа: результат pay(), status(), refund() и проверенного вебхука.
 * Поля, которых провайдер не сообщил, остаются null.
 */
final readonly class PaymentResult implements JsonSerializable
{
    /**
     * @param int|null $amount      сумма платежа в минимальных единицах валюты
     * @param int|null $finalAmount сколько реально списано (за вычетом возвратов)
     * @param array<string, mixed> $raw исходный ответ провайдера без изменений
     */
    public function __construct(
        public string $driver,
        public PaymentStatus $status,
        public ?string $paymentId = null,
        public ?string $paymentUrl = null,
        public ?int $amount = null,
        public ?int $finalAmount = null,
        public ?string $currency = null,
        public ?string $reference = null,
        public ?string $failureReason = null,
        public ?DateTimeImmutable $modifiedAt = null,
        public array $raw = [],
    ) {}

    public function isPaid(): bool
    {
        return $this->status->isPaid();
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }

    /** Разбор даты провайдера (ISO 8601). Мусор не должен ронять обработку платежа, поэтому он превращается в null. */
    public static function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    public function jsonSerialize(): array
    {
        return [
            'driver' => $this->driver,
            'status' => $this->status->value,
            'payment_id' => $this->paymentId,
            'payment_url' => $this->paymentUrl,
            'amount' => $this->amount,
            'final_amount' => $this->finalAmount,
            'currency' => $this->currency,
            'reference' => $this->reference,
            'failure_reason' => $this->failureReason,
            'modified_at' => $this->modifiedAt?->format(DateTimeInterface::ATOM),
            'raw' => $this->raw,
        ];
    }
}
