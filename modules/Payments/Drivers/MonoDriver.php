<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use Modules\Payments\Contracts\PaymentDriverContract;
use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;
use Modules\Payments\Exceptions\PaymentException;

/** Mono acquiring: POST /api/merchant/invoice/create. */
final class MonoDriver implements PaymentDriverContract
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config) {}

    public function pay(PaymentRequest $request): PaymentResult
    {
        $token = trim((string) ($this->config['token'] ?? ''));
        if ($token === '') {
            throw new PaymentException('Для MonoPay не задан PAYMENT_TOKEN.');
        }

        $base = rtrim((string) ($this->config['url'] ?? 'https://api.monobank.ua'), '/');
        $endpoint = $base . '/api/merchant/invoice/create';

        # Только разрешённые поля API. metadata и sandbox-сценарии сюда попасть не могут.
        $payload = [
            'amount' => $request->amount,
            'ccy' => $this->currencyCode($request->currency),
        ];
        if ($request->redirectUrl !== null) $payload['redirectUrl'] = $request->redirectUrl;
        if ($request->webhookUrl !== null) $payload['webHookUrl'] = $request->webhookUrl;
        if ($request->reference !== null) $payload['merchantPaymInfo'] = ['reference' => $request->reference];
        if ($request->description !== null) $payload['merchantPaymInfo']['destination'] = $request->description;

        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\nX-Token: {$token}\r\n",
            'content' => json_encode($payload, JSON_THROW_ON_ERROR),
            'timeout' => (float) ($this->config['timeout'] ?? 15),
            'ignore_errors' => true,
        ]]);

        $response = @file_get_contents($endpoint, false, $context);
        if ($response === false) {
            throw new PaymentException('Не удалось подключиться к API Monobank.');
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new PaymentException('Monobank вернул некорректный JSON.');
        }

        $statusLine = $http_response_header[0] ?? '';
        if (preg_match('/\s([45]\d\d)\s/', $statusLine, $match)) {
            throw new PaymentException('Monobank API: HTTP ' . $match[1] . ' — ' . (string) ($data['errText'] ?? $data['errCode'] ?? 'ошибка запроса'));
        }

        if (empty($data['invoiceId']) || empty($data['pageUrl'])) {
            throw new PaymentException('Monobank не вернул invoiceId или pageUrl.');
        }

        return new PaymentResult('mono', 'pending', (string) $data['invoiceId'], (string) $data['pageUrl'], $data);
    }

    private function currencyCode(string $currency): int
    {
        return match (strtoupper($currency)) {
            'UAH' => 980,
            'USD' => 840,
            'EUR' => 978,
            default => throw new PaymentException("Валюта {$currency} не поддерживается MonoPay.") ,
        };
    }
}
