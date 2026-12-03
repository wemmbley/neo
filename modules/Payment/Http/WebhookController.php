<?php

declare(strict_types=1);

namespace Modules\Payment\Http;

use Modules\Payment\Exceptions\InvalidWebhookException;
use Modules\Payment\Exceptions\UnknownDriverException;
use Modules\Payment\PaymentManager;
use Neo\Network\Http\JsonResponse;
use Neo\Network\Http\Request;

/**
 * POST /payment/webhook/{driver}
 *
 * 200 — уведомление проверено и опубликовано событиями (провайдер перестаёт повторять отправку).
 * 403 — подпись не прошла. 404 — нет такого драйвера.
 * Любая другая ошибка (сеть, сбой слушателя) превращается в 500: провайдер повторит уведомление.
 */
final class WebhookController
{
    public function __construct(private readonly PaymentManager $payments) {}

    public function handle(Request $request, string $driver): JsonResponse
    {
        $headers = [];
        foreach ($request->headers()->toArray() as $name => $value) {
            $headers[$name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        try {
            $result = $this->payments->webhook($driver, $request->getContent(), $headers);
        } catch (UnknownDriverException) {
            return new JsonResponse(['ok' => false, 'error' => 'unknown_driver'], 404);
        } catch (InvalidWebhookException) {
            return new JsonResponse(['ok' => false, 'error' => 'invalid_webhook'], 403);
        }

        return new JsonResponse(['ok' => true, 'payment_id' => $result->paymentId, 'status' => $result->status->value]);
    }
}
