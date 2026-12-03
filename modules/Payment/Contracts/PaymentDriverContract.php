<?php

declare(strict_types=1);

namespace Modules\Payment\Contracts;

use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\DTO\PaymentResult;
use Modules\Payment\Exceptions\InvalidWebhookException;
use Modules\Payment\Exceptions\PaymentException;

/**
 * Единый контракт платёжного провайдера Neo. Реализуйте его, чтобы подключить свой эквайринг:
 * `Payment::extend('liqpay', fn (array $config) => new LiqPayDriver($config))`.
 *
 * Сумма везде в минимальных единицах валюты (копейки). Драйвер сводит статусы провайдера
 * к {@see \Modules\Payment\Enums\PaymentStatus} и любой сбой выражает {@see PaymentException}.
 */
interface PaymentDriverContract
{
    /** Ключ драйвера: mono, nova, w4p, fondy, sandbox. */
    public function name(): string;

    /** Создаёт платёж. paymentUrl результата — куда отправить покупателя. */
    public function pay(PaymentRequest $request): PaymentResult;

    /** Запрашивает актуальное состояние платежа у провайдера. */
    public function status(string $paymentId): PaymentResult;

    /**
     * Возврат. $amount = null — на всю сумму.
     * Статус результата: Pending (в обработке), Refunded (выполнен), Failed (отклонён).
     */
    public function refund(string $paymentId, ?int $amount = null): PaymentResult;

    /**
     * Проверяет подлинность входящего уведомления и приводит его к PaymentResult.
     * Ничего не доверяет телу, пока не проверена подпись.
     *
     * @param array<string, string> $headers заголовки запроса; регистр имён не важен
     * @throws InvalidWebhookException подпись неверна или тело повреждено
     */
    public function webhook(string $body, array $headers): PaymentResult;
}
