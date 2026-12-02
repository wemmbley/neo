<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use Modules\Payments\Contracts\PaymentDriverContract;
use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;
use Modules\Payments\Exceptions\PaymentException;

/** Клиент локальной песочницы. Не содержит сетевых адресов и токенов боевых провайдеров. */
final class SandboxDriver implements PaymentDriverContract
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config) {}

    public function pay(PaymentRequest $request): PaymentResult
    {
        $url = rtrim((string) ($this->config['url'] ?? 'http://127.0.0.1:9953'), '/') . '/api/payments';
        $payload = ['payment' => $request->toArray()];

        # Настраиваемый ответ принадлежит только sandbox-запросу и никогда не передаётся MonoDriver.
        if (isset($request->metadata['sandbox']) && is_array($request->metadata['sandbox'])) {
            $payload['scenario'] = $request->metadata['sandbox'];
        }

        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => $body,
            'timeout' => (float) ($this->config['timeout'] ?? 5),
            'ignore_errors' => true,
        ]]);

        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new PaymentException("Sandbox недоступна по адресу {$url}. Запустите php cli serve:payment-sandbox.");
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new PaymentException('Sandbox вернула некорректный JSON.');
        }

        return new PaymentResult(
            driver: 'sandbox',
            status: (string) ($data['status'] ?? 'pending'),
            paymentId: isset($data['payment_id']) ? (string) $data['payment_id'] : null,
            paymentUrl: isset($data['payment_url']) ? (string) $data['payment_url'] : null,
            raw: $data,
        );
    }
}
