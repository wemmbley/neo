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
 * Monobank acquiring (https://api.monobank.ua/docs/acquiring.html).
 *
 *   создать    POST /api/merchant/invoice/create
 *   статус     GET  /api/merchant/invoice/status?invoiceId=
 *   возврат    POST /api/merchant/invoice/cancel
 *   ключ       GET  /api/merchant/pubkey  (для проверки подписи вебхука)
 *
 * Граница с песочницей: тело запроса здесь собирается заново из белого списка полей API.
 * `metadata` и сценарии песочницы в запрос попасть не могут физически, а не «потому что так принято».
 */
final class MonoDriver implements PaymentDriverContract
{
    private const array CURRENCIES = ['UAH' => 980, 'USD' => 840, 'EUR' => 978];

    /** Как часто разрешено перечитывать публичный ключ при неверной подписи (защита от флуда поддельными вебхуками). */
    private const int KEY_REFRESH_COOLDOWN = 60;

    private ?string $publicKey = null;

    private int $publicKeyAt = 0;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config, private readonly Factory $http) {}

    public function name(): string
    {
        return 'mono';
    }

    public function pay(PaymentRequest $request): PaymentResult
    {
        $payload = [
            'amount' => $request->amount,
            'ccy' => $this->currencyCode($request->currency),
        ];

        $info = array_filter([
            'reference' => $request->reference,
            'destination' => $request->description,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        if ($info !== []) {
            $payload['merchantPaymInfo'] = $info;
        }
        if ($request->redirectUrl !== null) {
            $payload['redirectUrl'] = $request->redirectUrl;
        }
        if ($request->webhookUrl !== null) {
            $payload['webHookUrl'] = $request->webhookUrl;
        }

        $data = $this->call('POST', '/api/merchant/invoice/create', $payload);

        if (empty($data['invoiceId']) || empty($data['pageUrl'])) {
            throw new PaymentException('Monobank не вернул invoiceId или pageUrl.');
        }

        return new PaymentResult(
            driver: 'mono',
            status: PaymentStatus::Pending,
            paymentId: (string) $data['invoiceId'],
            paymentUrl: (string) $data['pageUrl'],
            amount: $request->amount,
            currency: strtoupper($request->currency),
            reference: $request->reference,
            raw: $data,
        );
    }

    public function status(string $paymentId): PaymentResult
    {
        return $this->invoice($this->call('GET', '/api/merchant/invoice/status', ['invoiceId' => $paymentId]));
    }

    public function refund(string $paymentId, ?int $amount = null): PaymentResult
    {
        if ($amount !== null && $amount < 1) {
            throw new PaymentException('Сумма возврата должна быть положительным целым числом в копейках.');
        }

        $payload = ['invoiceId' => $paymentId];
        if ($amount !== null) {
            $payload['amount'] = $amount;
        }

        $data = $this->call('POST', '/api/merchant/invoice/cancel', $payload);

        # Ответ cancel — это состояние возврата (processing | success | failure), а не платежа.
        $status = match (strtolower((string) ($data['status'] ?? ''))) {
            'processing' => PaymentStatus::Pending,
            'success' => PaymentStatus::Refunded,
            'failure' => PaymentStatus::Failed,
            default => throw new PaymentException('Monobank вернул неизвестный статус возврата.'),
        };

        return new PaymentResult(
            driver: 'mono',
            status: $status,
            paymentId: $paymentId,
            amount: $amount,
            modifiedAt: PaymentResult::parseDate($data['modifiedDate'] ?? null),
            raw: $data,
        );
    }

    /**
     * Monobank подписывает тело вебхука ECDSA (SHA-256) и кладёт подпись в base64 в заголовок X-Sign.
     * Проверка идёт по публичному ключу из /api/merchant/pubkey.
     */
    public function webhook(string $body, array $headers): PaymentResult
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $sign = $headers['x-sign'] ?? null;
        $sign = is_array($sign) ? ($sign[0] ?? null) : $sign;

        if (!is_string($sign) || $sign === '') {
            throw new InvalidWebhookException('В вебхуке Monobank нет заголовка X-Sign.');
        }

        $signature = base64_decode($sign, true);
        if ($signature === false || $signature === '') {
            throw new InvalidWebhookException('Заголовок X-Sign не является корректным base64.');
        }

        if (!$this->verify($body, $signature, $this->publicKey())) {
            # Ключ мог смениться: один раз перечитываем, но не чаще раза в минуту.
            if (time() - $this->publicKeyAt < self::KEY_REFRESH_COOLDOWN || !$this->verify($body, $signature, $this->publicKey(refresh: true))) {
                throw new InvalidWebhookException('Подпись вебхука Monobank не прошла проверку.');
            }
        }

        $data = json_decode($body, true);
        if (!is_array($data) || empty($data['invoiceId']) || !isset($data['status'])) {
            throw new InvalidWebhookException('Тело вебхука Monobank не содержит invoiceId и status.');
        }

        return $this->invoice($data);
    }

    /** @param array<string, mixed> $data тело ответа status или вебхука */
    private function invoice(array $data): PaymentResult
    {
        if (empty($data['invoiceId']) || !isset($data['status'])) {
            throw new PaymentException('Monobank вернул состояние без invoiceId или status.');
        }

        $reference = $data['reference'] ?? ($data['merchantPaymInfo']['reference'] ?? null);
        $failure = $data['failureReason'] ?? (isset($data['errCode']) ? 'errCode ' . $data['errCode'] : null);

        return new PaymentResult(
            driver: 'mono',
            status: PaymentStatus::fromMono((string) $data['status']),
            paymentId: (string) $data['invoiceId'],
            amount: isset($data['amount']) ? (int) $data['amount'] : null,
            finalAmount: isset($data['finalAmount']) ? (int) $data['finalAmount'] : null,
            currency: isset($data['ccy']) ? $this->currencyName((int) $data['ccy']) : null,
            reference: $reference !== null ? (string) $reference : null,
            failureReason: $failure !== null ? (string) $failure : null,
            modifiedAt: PaymentResult::parseDate($data['modifiedDate'] ?? null),
            raw: $data,
        );
    }

    private function verify(string $body, string $signature, string $pem): bool
    {
        return openssl_verify($body, $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    private function publicKey(bool $refresh = false): string
    {
        if ($this->publicKey === null || $refresh) {
            $data = $this->call('GET', '/api/merchant/pubkey');
            $pem = base64_decode((string) ($data['key'] ?? ''), true);

            if ($pem === false || !str_contains($pem, 'PUBLIC KEY')) {
                throw new PaymentException('Monobank вернул некорректный публичный ключ.');
            }

            $this->publicKey = $pem;
            $this->publicKeyAt = time();
        }

        return $this->publicKey;
    }

    /**
     * @param array<string, mixed> $data для GET уходит в query, для POST — в JSON-тело
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $data = []): array
    {
        $token = trim((string) ($this->config['token'] ?? ''));
        if ($token === '') {
            throw new PaymentException('Для MonoPay не задан PAYMENT_TOKEN.');
        }

        $base = rtrim((string) ($this->config['url'] ?? '') ?: 'https://api.monobank.ua', '/');

        try {
            $response = $this->http
                ->baseUrl($base)
                ->withHeaders(['X-Token' => $token])
                ->acceptJson()
                ->timeout((float) ($this->config['timeout'] ?? 15))
                ->send($method, $path, $data === [] ? null : $data);
        } catch (HttpClientException $e) {
            throw new PaymentException('Не удалось связаться с API Monobank: ' . $e->getMessage(), 0, $e);
        }

        $json = $response->json();

        if ($response->failed()) {
            $reason = is_array($json) ? (string) ($json['errText'] ?? $json['errCode'] ?? '') : '';

            throw new PaymentException('Monobank API: HTTP ' . $response->status() . ' — ' . ($reason !== '' ? $reason : 'ошибка запроса'));
        }

        if (!is_array($json)) {
            throw new PaymentException('Monobank вернул некорректный JSON.');
        }

        return $json;
    }

    private function currencyCode(string $currency): int
    {
        return self::CURRENCIES[strtoupper($currency)]
            ?? throw new PaymentException("Валюта {$currency} не поддерживается MonoPay.");
    }

    private function currencyName(int $code): ?string
    {
        $name = array_search($code, self::CURRENCIES, true);

        return $name === false ? null : $name;
    }
}
