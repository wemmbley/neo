<?php

declare(strict_types=1);

namespace Modules\Payments\Server;

use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Http\Server\Socket\Connection;
use Neo\Network\Http\Server\Socket\ParsedRequest;
use Neo\Network\Http\Server\Socket\SocketServer;
use Throwable;

/** Локальный HTTP-шлюз сценариев оплаты. Не содержит сетевого клиента к реальным банкам. */
final class PaymentSandboxServer
{
    private SocketServer $server;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        $loop = new StreamLoop();
        $this->server = new SocketServer($loop, $this->handle(...), [
            'host' => (string) ($config['host'] ?? '127.0.0.1'),
            'port' => (int) ($config['port'] ?? 9953),
            'name' => 'Neo Payment Sandbox',
            'max_body' => 1024 * 1024,
        ]);
        $this->server->onError(static function (Throwable $e): void {
            error_log('[payment-sandbox] ' . $e::class . ': ' . $e->getMessage());
        });
    }

    public function start(): void { $this->server->start(); }

    private function handle(ParsedRequest $request, Connection $connection): void
    {
        if ($request->method === 'GET' && $request->path === '/health') {
            $this->json($connection, 200, ['ok' => true, 'service' => 'neo-payment-sandbox']);
            return;
        }

        if ($request->method !== 'POST' || $request->path !== '/api/payments') {
            $this->json($connection, 404, ['error' => 'not_found']);
            return;
        }

        try {
            $payload = json_decode($request->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->json($connection, 400, ['error' => 'invalid_json']);
            return;
        }

        if (!is_array($payload) || !is_array($payload['payment'] ?? null)) {
            $this->json($connection, 422, ['error' => 'payment_required']);
            return;
        }

        $paymentData = $payload['payment'];
        $scenario = is_array($payload['scenario'] ?? null) ? $payload['scenario'] : [];
        $status = (int) ($scenario['http_status'] ?? 200);
        if ($status < 200 || $status > 599) $status = 200;

        # Пользователь задаёт тело ответа целиком. Служебные поля по умолчанию — только если ответ не задан.
        $response = $scenario['response'] ?? [
            'status' => (string) ($scenario['status'] ?? 'succeeded'),
            'payment_id' => (string) ($scenario['payment_id'] ?? ('sandbox_' . bin2hex(random_bytes(8)))),
            'payment_url' => $scenario['payment_url'] ?? null,
            'amount' => $paymentData['amount'] ?? null,
            'currency' => $paymentData['currency'] ?? 'UAH',
            'reference' => $paymentData['reference'] ?? null,
        ];

        if (!is_array($response)) {
            $this->json($connection, 422, ['error' => 'scenario.response_must_be_object']);
            return;
        }

        $this->json($connection, $status, $response);
    }

    /** @param array<string, mixed> $data */
    private function json(Connection $connection, int $status, array $data): void
    {
        $connection->respond($status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'], json_encode($data, JSON_THROW_ON_ERROR));
    }
}
