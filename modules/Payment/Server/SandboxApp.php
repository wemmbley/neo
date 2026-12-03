<?php

declare(strict_types=1);

namespace Modules\Payment\Server;

use Closure;
use JsonException;
use Modules\Payment\Enums\PaymentStatus;
use Modules\Payment\Exceptions\PaymentException;

/**
 * Приложение песочницы: маршруты, сценарии и состояние платежей. Про сокеты не знает.
 *
 *   GET  /health
 *   POST /api/payments                         создать платёж  {payment: {...}, scenario?: {...}}
 *   GET  /api/payments/{id}                    состояние платежа
 *   POST /api/payments/{id}/refund             возврат         {amount?}
 *   GET  /payment/sandbox/invoice/{id}         страница оплаты    ┐ только при APP_DEBUG,
 *   POST /payment/sandbox/invoice/{id}/pay     кнопка «Оплатить»  │ иначе 404
 *   POST /payment/sandbox/invoice/{id}/decline кнопка «Отклонить» ┘
 */
final class SandboxApp
{
    private const string PAGE = '/payment/sandbox/invoice/';

    /**
     * @param Closure(string, array<string, mixed>): string $render рисует шаблон: view('payment::sandbox.invoice', $data)
     */
    public function __construct(
        private readonly InvoiceStore $store,
        private readonly WebhookSender $webhooks,
        private readonly Closure $render,
        private readonly bool $debug,
        private readonly string $publicUrl = 'http://127.0.0.1:9953',
    ) {}

    public function handle(string $method, string $path, string $body = '', ?string $host = null): SandboxResponse
    {
        $method = strtoupper($method);
        $base = $this->baseUrl($host);

        if ($path === '/health' && $method === 'GET') {
            return SandboxResponse::json(200, ['ok' => true, 'service' => 'neo-payment-sandbox', 'debug' => $this->debug, 'payments' => $this->store->count()]);
        }

        if ($path === '/api/payments') {
            return $method === 'POST' ? $this->create($body, $base) : $this->notAllowed('POST');
        }

        if (preg_match('#^/api/payments/([^/]+)$#', $path, $m) === 1) {
            return $method === 'GET' ? $this->show(rawurldecode($m[1])) : $this->notAllowed('GET');
        }

        if (preg_match('#^/api/payments/([^/]+)/refund$#', $path, $m) === 1) {
            return $method === 'POST' ? $this->refund(rawurldecode($m[1]), $body) : $this->notAllowed('POST');
        }

        # Страница оплаты — это «интерфейс банка»: она существует только в отладочном режиме.
        if ($this->debug && preg_match('#^' . preg_quote(self::PAGE, '#') . '([^/]+)(?:/(pay|decline))?$#', $path, $m) === 1) {
            $id = rawurldecode($m[1]);
            $action = $m[2] ?? null;

            if ($action === null) {
                return $method === 'GET' ? $this->page($id) : $this->notAllowed('GET');
            }

            return $method === 'POST' ? $this->decide($id, $action) : $this->notAllowed('POST');
        }

        return SandboxResponse::json(404, ['error' => 'not_found']);
    }

    # ---------------------------------------------------------------- JSON API

    private function create(string $body, string $base): SandboxResponse
    {
        $payload = $this->decode($body);
        if ($payload === null) {
            return SandboxResponse::json(400, ['error' => 'invalid_json']);
        }

        $payment = $payload['payment'] ?? null;
        if (!is_array($payment)) {
            return SandboxResponse::json(422, ['error' => 'payment_required']);
        }

        $amount = $payment['amount'] ?? null;
        if (!is_int($amount) || $amount < 1) {
            return SandboxResponse::json(422, ['error' => 'invalid_amount', 'message' => 'payment.amount — положительное целое в минимальных единицах валюты.']);
        }

        $scenario = is_array($payload['scenario'] ?? null) ? $payload['scenario'] : [];

        $httpStatus = (int) ($scenario['http_status'] ?? 200);
        if ($httpStatus < 200 || $httpStatus > 599) {
            $httpStatus = 200;
        }

        if (isset($scenario['response']) && !is_array($scenario['response'])) {
            return SandboxResponse::json(422, ['error' => 'scenario.response_must_be_object']);
        }

        $status = null;
        if (isset($scenario['status'])) {
            try {
                $status = PaymentStatus::fromLoose((string) $scenario['status']);
            } catch (PaymentException $e) {
                return SandboxResponse::json(422, ['error' => 'scenario.status_invalid', 'message' => $e->getMessage()]);
            }
        }

        # Сценарий «банк ответил ошибкой»: платёж не создаётся и вебхука не будет.
        if ($httpStatus >= 400) {
            return SandboxResponse::json($httpStatus, $scenario['response'] ?? [
                'error' => 'sandbox_scenario',
                'message' => "Сценарий песочницы: http_status={$httpStatus}.",
            ]);
        }

        $id = isset($scenario['payment_id']) && is_scalar($scenario['payment_id']) && (string) $scenario['payment_id'] !== ''
            ? (string) $scenario['payment_id']
            : 'sbx_' . bin2hex(random_bytes(8));

        $invoice = new Invoice(
            id: $id,
            amount: $amount,
            currency: strtoupper($this->text($payment['currency'] ?? null) ?? 'UAH'),
            description: $this->text($payment['description'] ?? null),
            reference: $this->text($payment['reference'] ?? null),
            redirectUrl: $this->httpUrl($payment['redirect_url'] ?? null),
            webhookUrl: $this->text($payment['webhook_url'] ?? null),
            paymentUrl: $base . self::PAGE . rawurlencode($id),
        );

        $instant = $status !== null && $status !== PaymentStatus::Pending;
        if ($instant) {
            $invoice->force($status, $status === PaymentStatus::Failed ? ($this->text($scenario['failure_reason'] ?? null) ?? 'declined_by_scenario') : null);
        }

        $this->store->put($invoice);

        if ($instant) {
            $this->webhooks->send($invoice);
        }

        if (isset($scenario['response'])) {
            return SandboxResponse::json($httpStatus, $scenario['response']);
        }

        $response = $invoice->toArray();
        if (isset($scenario['payment_url']) && is_scalar($scenario['payment_url'])) {
            $response['payment_url'] = (string) $scenario['payment_url'];
        }
        if (is_array($scenario['fields'] ?? null)) {
            $response = array_replace($response, $scenario['fields']);
        }

        return SandboxResponse::json($httpStatus, $response);
    }

    private function show(string $id): SandboxResponse
    {
        $invoice = $this->store->find($id);

        return $invoice === null ? $this->missing() : SandboxResponse::json(200, $invoice->toArray());
    }

    private function refund(string $id, string $body): SandboxResponse
    {
        $invoice = $this->store->find($id);
        if ($invoice === null) {
            return $this->missing();
        }

        $data = $body === '' ? [] : $this->decode($body);
        if ($data === null) {
            return SandboxResponse::json(400, ['error' => 'invalid_json']);
        }

        $amount = $data['amount'] ?? null;
        if ($amount !== null && !is_int($amount)) {
            return SandboxResponse::json(422, ['error' => 'invalid_amount', 'message' => 'amount — целое число в минимальных единицах валюты.']);
        }

        $refunded = $amount ?? ($invoice->amount - $invoice->refunded);

        if (!$invoice->refund($amount)) {
            return SandboxResponse::json(409, [
                'error' => 'not_refundable',
                'message' => 'Вернуть можно только оплаченный платёж и не больше, чем осталось неповёрнутым.',
            ]);
        }

        $this->webhooks->send($invoice);

        return SandboxResponse::json(200, $invoice->toArray() + ['refund_amount' => $refunded]);
    }

    # ---------------------------------------------------------------- страница оплаты (APP_DEBUG)

    private function page(string $id): SandboxResponse
    {
        $invoice = $this->store->find($id);
        if ($invoice === null) {
            return SandboxResponse::html(404, ($this->render)('payment::sandbox.invoice', ['invoice' => null, 'id' => $id]));
        }

        $last = $invoice->deliveries === [] ? null : $invoice->deliveries[array_key_last($invoice->deliveries)];

        return SandboxResponse::html(200, ($this->render)('payment::sandbox.invoice', [
            'invoice' => $invoice,
            'id' => $invoice->id,
            'amount' => $this->money($invoice->amount),
            'finalAmount' => $invoice->finalAmount() === null ? null : $this->money($invoice->finalAmount()),
            'refunded' => $invoice->refunded > 0 ? $this->money($invoice->refunded) : null,
            'status' => $invoice->status->value,
            'isOpen' => $invoice->isOpen(),
            'payAction' => self::PAGE . rawurlencode($invoice->id) . '/pay',
            'declineAction' => self::PAGE . rawurlencode($invoice->id) . '/decline',
            'delivery' => $last,
            'hasWebhook' => $invoice->webhookUrl !== null && $invoice->webhookUrl !== '',
        ]));
    }

    private function decide(string $id, string $action): SandboxResponse
    {
        $invoice = $this->store->find($id);
        if ($invoice === null) {
            return SandboxResponse::html(404, ($this->render)('payment::sandbox.invoice', ['invoice' => null, 'id' => $id]));
        }

        $changed = $action === 'pay' ? $invoice->pay() : $invoice->decline();
        if ($changed) {
            $this->webhooks->send($invoice);
        }

        # PRG: повторная отправка формы (F5) не должна ничего менять.
        return SandboxResponse::redirect(self::PAGE . rawurlencode($invoice->id));
    }

    # ---------------------------------------------------------------- вспомогательное

    /** @return array<string, mixed>|null */
    private function decode(string $body): ?array
    {
        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Ссылка возврата попадает в href: пропускаем только http(s), чтобы не получить javascript: в странице. */
    private function httpUrl(mixed $value): ?string
    {
        $url = $this->text($value);

        return $url !== null && preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    private function money(int $minor): string
    {
        return number_format($minor / 100, 2, '.', ' ');
    }

    /** Адрес песочницы для ссылок: из Host запроса (работает в Docker и по LAN-адресу), иначе из конфига. */
    private function baseUrl(?string $host): string
    {
        return $host !== null && preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9a-fA-F:]+\](:\d{1,5})?$/', $host) === 1
            ? 'http://' . $host
            : rtrim($this->publicUrl, '/');
    }

    private function missing(): SandboxResponse
    {
        return SandboxResponse::json(404, ['error' => 'payment_not_found']);
    }

    private function notAllowed(string $allow): SandboxResponse
    {
        return new SandboxResponse(405, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Allow' => $allow,
        ], json_encode(['error' => 'method_not_allowed'], JSON_THROW_ON_ERROR));
    }
}
