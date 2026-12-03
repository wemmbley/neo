<?php

declare(strict_types=1);

namespace Modules\Payment\Drivers;

use Modules\Payment\Contracts\PaymentDriverContract;
use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\DTO\PaymentResult;
use Modules\Payment\Enums\PaymentStatus;
use Modules\Payment\Exceptions\InvalidWebhookException;
use Modules\Payment\Exceptions\PaymentException;
use Neo\Network\Http\Client\Exceptions\HttpClientException;
use Neo\Network\Http\Client\Factory;

/**
 * Клиент локальной песочницы (`php cli serve:payment-sandbox`).
 *
 * Граница с боем: сценарий (желаемый ответ сервера) живёт только здесь и уходит только на адрес песочницы
 * `payment.sandbox.url`. У этого класса нет ни токенов, ни адресов боевых провайдеров, а MonoDriver
 * не умеет сериализовать сценарий вообще.
 *
 * Сценарий задаётся в `PaymentRequest::metadata['sandbox']` (все ключи необязательны):
 *   http_status  HTTP-статус ответа на создание платежа (например, 500 — «банк лёг»)
 *   status       статус создаваемого платежа: succeeded, declined, pending… Итоговый статус
 *                сразу применяется к платежу, а песочница отправляет вебхук
 *   payment_id   свой идентификатор платежа
 *   payment_url  своя ссылка оплаты
 *   fields       любые поля стандартного ответа: ['amount' => 1, 'failure_reason' => 'card_blocked']
 *   response     тело ответа целиком; заменяет стандартное
 */
final class SandboxDriver implements PaymentDriverContract
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config, private readonly Factory $http) {}

    public function name(): string
    {
        return 'sandbox';
    }

    public function pay(PaymentRequest $request): PaymentResult
    {
        $payment = $request->toArray();
        $scenario = [];

        # Сценарий едет в запросе: metadata['sandbox']. Дальше песочницы он не уходит (см. MonoDriver).
        if (isset($payment['metadata']['sandbox']) && is_array($payment['metadata']['sandbox'])) {
            $scenario = $payment['metadata']['sandbox'];
            unset($payment['metadata']['sandbox']);
        }

        $payload = ['payment' => $payment];
        if ($scenario !== []) {
            $payload['scenario'] = $scenario;
        }

        return $this->result($this->call('POST', '/api/payments', $payload));
    }

    public function status(string $paymentId): PaymentResult
    {
        return $this->result($this->call('GET', '/api/payments/' . rawurlencode($paymentId)));
    }

    public function refund(string $paymentId, ?int $amount = null): PaymentResult
    {
        if ($amount !== null && $amount < 1) {
            throw new PaymentException('Сумма возврата должна быть положительным целым числом в минимальных единицах валюты.');
        }

        $data = $this->call('POST', '/api/payments/' . rawurlencode($paymentId) . '/refund', $amount === null ? [] : ['amount' => $amount]);

        # Ответ 200 значит «возврат выполнен»; статус самого платежа лежит в raw['status'].
        return new PaymentResult(
            driver: 'sandbox',
            status: PaymentStatus::Refunded,
            paymentId: $paymentId,
            amount: isset($data['refund_amount']) ? (int) $data['refund_amount'] : $amount,
            finalAmount: isset($data['final_amount']) ? (int) $data['final_amount'] : null,
            currency: isset($data['currency']) ? (string) $data['currency'] : null,
            reference: isset($data['reference']) ? (string) $data['reference'] : null,
            modifiedAt: PaymentResult::parseDate($data['modified_at'] ?? null),
            raw: $data,
        );
    }

    /**
     * Песочница подписывает тело вебхука: X-Sign = base64(HMAC-SHA256(body, PAYMENT_SANDBOX_SECRET)).
     * Устройство то же, что у боевых провайдеров: тело без проверенной подписи не принимается.
     */
    public function webhook(string $body, array $headers): PaymentResult
    {
        $this->assertEnabled();

        $headers = array_change_key_case($headers, CASE_LOWER);
        $sign = $headers['x-sign'] ?? null;
        $sign = is_array($sign) ? ($sign[0] ?? null) : $sign;

        $expected = base64_encode(hash_hmac('sha256', $body, $this->secret(), true));

        if (!is_string($sign) || !hash_equals($expected, $sign)) {
            throw new InvalidWebhookException('Подпись вебхука песочницы неверна. Проверьте PAYMENT_SANDBOX_SECRET.');
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new InvalidWebhookException('Тело вебхука песочницы не является JSON-объектом.');
        }

        try {
            return $this->result($data);
        } catch (PaymentException $e) {
            throw new InvalidWebhookException($e->getMessage(), 0, $e);
        }
    }

    /** @param array<string, mixed> $d ответ песочницы (стандартный или заданный сценарием) */
    private function result(array $d): PaymentResult
    {
        return new PaymentResult(
            driver: 'sandbox',
            status: PaymentStatus::fromLoose((string) ($d['status'] ?? 'pending')),
            paymentId: isset($d['payment_id']) ? (string) $d['payment_id'] : null,
            paymentUrl: isset($d['payment_url']) ? (string) $d['payment_url'] : null,
            amount: isset($d['amount']) ? (int) $d['amount'] : null,
            finalAmount: isset($d['final_amount']) ? (int) $d['final_amount'] : null,
            currency: isset($d['currency']) ? (string) $d['currency'] : null,
            reference: isset($d['reference']) ? (string) $d['reference'] : null,
            failureReason: isset($d['failure_reason']) ? (string) $d['failure_reason'] : null,
            modifiedAt: PaymentResult::parseDate($d['modified_at'] ?? null),
            raw: $d,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = []): array
    {
        $this->assertEnabled();

        $base = rtrim((string) ($this->config['url'] ?? '') ?: 'http://127.0.0.1:9953', '/');

        try {
            $response = $this->http
                ->baseUrl($base)
                ->acceptJson()
                ->timeout((float) ($this->config['timeout'] ?? 5))
                ->send($method, $path, $data === [] ? null : $data);
        } catch (HttpClientException $e) {
            throw new PaymentException("Sandbox недоступна по адресу {$base}. Запустите php cli serve:payment-sandbox. ({$e->getMessage()})", 0, $e);
        }

        $json = $response->json();

        if ($response->failed()) {
            $reason = is_array($json) ? (string) ($json['error'] ?? $json['message'] ?? '') : '';

            throw new PaymentException('Sandbox: HTTP ' . $response->status() . ($reason !== '' ? " — {$reason}" : ''));
        }

        if (!is_array($json)) {
            throw new PaymentException('Sandbox вернула некорректный JSON.');
        }

        return $json;
    }

    private function secret(): string
    {
        return (string) ($this->config['secret'] ?? '') ?: 'neo-sandbox';
    }

    /** Песочница «подтверждает» оплату без денег — на боевом окружении это недопустимо. */
    private function assertEnabled(): void
    {
        if (empty($this->config['enabled'])) {
            throw new PaymentException('Песочница платежей работает только при APP_DEBUG=true. Для боевого режима выберите настоящий драйвер (PAYMENT_DRIVER=mono).');
        }
    }
}
