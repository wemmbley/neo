<?php

declare(strict_types=1);

namespace Modules\Payments\DTO;

use InvalidArgumentException;

/** Не зависит от магазина, CMS или конкретной платёжной системы. */
final readonly class PaymentRequest
{
    /** @param array<string, mixed> $metadata */
    public function __construct(
        public int $amount,
        public string $currency = 'UAH',
        public ?string $description = null,
        public ?string $redirectUrl = null,
        public ?string $webhookUrl = null,
        public ?string $reference = null,
        public array $metadata = [],
    ) {
        if ($amount < 1) {
            throw new InvalidArgumentException('Сумма платежа должна быть положительным целым числом в минимальных единицах валюты.');
        }

        if (!preg_match('/^[A-Z]{3}$/', strtoupper($currency))) {
            throw new InvalidArgumentException('Валюта должна быть трёхбуквенным ISO-кодом.');
        }
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            amount: (int) ($data['amount'] ?? 0),
            currency: strtoupper((string) ($data['currency'] ?? 'UAH')),
            description: isset($data['description']) ? (string) $data['description'] : null,
            redirectUrl: isset($data['redirect_url']) ? (string) $data['redirect_url'] : null,
            webhookUrl: isset($data['webhook_url']) ? (string) $data['webhook_url'] : null,
            reference: isset($data['reference']) ? (string) $data['reference'] : null,
            metadata: is_array($data['metadata'] ?? null) ? $data['metadata'] : [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'description' => $this->description,
            'redirect_url' => $this->redirectUrl,
            'webhook_url' => $this->webhookUrl,
            'reference' => $this->reference,
            'metadata' => $this->metadata,
        ];
    }
}
