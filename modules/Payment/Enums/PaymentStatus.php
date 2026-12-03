<?php

declare(strict_types=1);

namespace Modules\Payment\Enums;

use Modules\Payment\Exceptions\PaymentException;

/**
 * Нормализованный статус платежа. Каждый драйвер сводит статусы провайдера к этому набору,
 * поэтому бизнес-код не зависит от того, кто принимал оплату.
 *
 * Для результата refund() значения читаются так: Pending — возврат в обработке,
 * Refunded — возврат выполнен, Failed — провайдер отклонил возврат.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Hold = 'hold';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case Expired = 'expired';

    /** Статус больше не изменится сам: после него ждать оплаты бессмысленно. */
    public function isFinal(): bool
    {
        return match ($this) {
            self::Pending, self::Hold => false,
            default => true,
        };
    }

    /** Деньги получены и не возвращены. */
    public function isPaid(): bool
    {
        return $this === self::Succeeded;
    }

    /**
     * Статусы Monobank acquiring: created, processing, hold, success, failure, reversed, expired.
     */
    public static function fromMono(string $status): self
    {
        return match (strtolower(trim($status))) {
            'created', 'processing' => self::Pending,
            'hold' => self::Hold,
            'success' => self::Succeeded,
            'failure' => self::Failed,
            'reversed' => self::Refunded,
            'expired' => self::Expired,
            default => throw new PaymentException("Monobank вернул неизвестный статус «{$status}»."),
        };
    }

    /**
     * Свободная запись статуса для песочницы: свои значения enum и привычные синонимы
     * (succeeded/success/paid, declined/failed/failure…), чтобы сценарий можно было писать «как в жизни».
     */
    public static function fromLoose(string $status): self
    {
        return match (strtolower(trim($status))) {
            'pending', 'created', 'processing', 'new' => self::Pending,
            'hold' => self::Hold,
            'succeeded', 'success', 'paid', 'approved' => self::Succeeded,
            'failed', 'failure', 'declined', 'rejected', 'canceled', 'cancelled' => self::Failed,
            'refunded', 'reversed' => self::Refunded,
            'expired' => self::Expired,
            default => throw new PaymentException("Неизвестный статус платежа «{$status}»."),
        };
    }
}
