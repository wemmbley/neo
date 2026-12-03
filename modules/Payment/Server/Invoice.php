<?php

declare(strict_types=1);

namespace Modules\Payment\Server;

use DateTimeImmutable;
use DateTimeInterface;
use Modules\Payment\Enums\PaymentStatus;

/** Платёж внутри песочницы. Живёт в памяти процесса и описывает то, что «знает банк». */
final class Invoice
{
    public int $refunded = 0;

    public ?string $failureReason = null;

    public PaymentStatus $status = PaymentStatus::Pending;

    public DateTimeImmutable $modifiedAt;

    /** @var list<array{at: string, status: int|null, error: string|null}> результаты отправки вебхука, последние в конце */
    public array $deliveries = [];

    public function __construct(
        public readonly string $id,
        public readonly int $amount,
        public readonly string $currency,
        public readonly ?string $description,
        public readonly ?string $reference,
        public readonly ?string $redirectUrl,
        public readonly ?string $webhookUrl,
        public string $paymentUrl,
        public readonly DateTimeImmutable $createdAt = new DateTimeImmutable(),
    ) {
        $this->modifiedAt = $this->createdAt;
    }

    /** Покупатель ещё может оплатить или отказаться. */
    public function isOpen(): bool
    {
        return $this->status === PaymentStatus::Pending || $this->status === PaymentStatus::Hold;
    }

    /** Покупатель оплатил. false, если платёж уже закрыт. */
    public function pay(): bool
    {
        return $this->transition(PaymentStatus::Succeeded);
    }

    /** Оплата отклонена. false, если платёж уже закрыт. */
    public function decline(string $reason = 'declined_by_user'): bool
    {
        return $this->transition(PaymentStatus::Failed, $reason);
    }

    /** Принудительно ставит статус (сценарий создания платежа). */
    public function force(PaymentStatus $status, ?string $reason = null): void
    {
        $this->status = $status;
        $this->failureReason = $reason;
        $this->touch();
    }

    /**
     * Возврат. null — всё, что ещё не возвращено. Возвращает false, если платёж не оплачен
     * или сумма больше остатка. Полностью возвращённый платёж получает статус Refunded.
     */
    public function refund(?int $amount): bool
    {
        $left = $this->amount - $this->refunded;
        $amount ??= $left;

        if ($this->status !== PaymentStatus::Succeeded || $amount < 1 || $amount > $left) {
            return false;
        }

        $this->refunded += $amount;
        if ($this->refunded === $this->amount) {
            $this->status = PaymentStatus::Refunded;
        }
        $this->touch();

        return true;
    }

    public function finalAmount(): ?int
    {
        return in_array($this->status, [PaymentStatus::Succeeded, PaymentStatus::Refunded], true)
            ? $this->amount - $this->refunded
            : null;
    }

    /** Формат ответов песочницы: его же читает SandboxDriver. @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'payment_id' => $this->id,
            'status' => $this->status->value,
            'amount' => $this->amount,
            'final_amount' => $this->finalAmount(),
            'currency' => $this->currency,
            'reference' => $this->reference,
            'description' => $this->description,
            'failure_reason' => $this->failureReason,
            'payment_url' => $this->paymentUrl,
            'created_at' => $this->createdAt->format(DateTimeInterface::ATOM),
            'modified_at' => $this->modifiedAt->format(DateTimeInterface::ATOM),
        ];
    }

    private function transition(PaymentStatus $to, ?string $reason = null): bool
    {
        if (!$this->isOpen()) {
            return false;
        }

        $this->status = $to;
        $this->failureReason = $reason;
        $this->touch();

        return true;
    }

    private function touch(): void
    {
        $this->modifiedAt = new DateTimeImmutable();
    }
}
