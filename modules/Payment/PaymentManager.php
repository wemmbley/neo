<?php

declare(strict_types=1);

namespace Modules\Payment;

use Closure;
use Modules\Payment\Contracts\PaymentDriverContract;
use Modules\Payment\DTO\PaymentRequest;
use Modules\Payment\DTO\PaymentResult;
use Modules\Payment\Drivers\MonoDriver;
use Modules\Payment\Drivers\SandboxDriver;
use Modules\Payment\Drivers\UnsupportedDriver;
use Modules\Payment\Exceptions\UnknownDriverException;
use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Network\Http\Client\Factory;

/**
 * Точка выбора драйвера и единственное место, где платёжные операции превращаются в события:
 *
 *   payment.created   (PaymentRequest, PaymentResult)  платёж создан у провайдера
 *   payment.webhook   (PaymentResult)                  проверенное уведомление провайдера
 *   payment.finished  (PaymentResult)                  то же, если статус финальный
 */
final class PaymentManager
{
    /** @var array<string, Closure(array<string, mixed>): PaymentDriverContract> */
    private array $custom = [];

    /** @var array<string, PaymentDriverContract> */
    private array $drivers = [];

    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly Factory $http,
        private readonly ?Dispatcher $events = null,
    ) {}

    /**
     * Создаёт запрос с валютой и URL по умолчанию из конфига.
     *
     * @param array<string, mixed> $options
     */
    public function make(int $amount, array $options = []): PaymentRequest
    {
        return PaymentRequest::fromArray(array_merge([
            'amount' => $amount,
            'currency' => $this->config['currency'] ?? 'UAH',
            'redirect_url' => $this->config['redirect_url'] ?? null,
            'webhook_url' => $this->config['webhook_url'] ?? null,
        ], $options));
    }

    /**
     * Подключает свой драйвер: `$manager->extend('liqpay', fn (array $config) => new LiqPayDriver($config))`.
     * Конфиг драйвера берётся из `payment.<имя>`.
     *
     * @param Closure(array<string, mixed>): PaymentDriverContract $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $name = strtolower($name);
        $this->custom[$name] = $factory;
        unset($this->drivers[$name]);
    }

    public function driver(?string $name = null): PaymentDriverContract
    {
        $name = strtolower($name ?: (string) ($this->config['driver'] ?? 'sandbox'));

        # Драйвер хранит состояние (например, публичный ключ Mono), поэтому он один на процесс.
        return $this->drivers[$name] ??= $this->resolve($name);
    }

    public function pay(PaymentRequest $request, ?string $driver = null): PaymentResult
    {
        $result = $this->driver($driver)->pay($request);
        $this->events?->dispatch('payment.created', [$request, $result]);

        return $result;
    }

    public function status(string $paymentId, ?string $driver = null): PaymentResult
    {
        return $this->driver($driver)->status($paymentId);
    }

    public function refund(string $paymentId, ?int $amount = null, ?string $driver = null): PaymentResult
    {
        return $this->driver($driver)->refund($paymentId, $amount);
    }

    /**
     * Принимает уведомление провайдера: проверяет подлинность и публикует события.
     * Слушатели получают только проверенные данные. Вебхуки могут приходить повторно и не по порядку:
     * сравнивайте PaymentResult::$modifiedAt и делайте обработчики идемпотентными.
     *
     * @param array<string, string> $headers
     */
    public function webhook(string $driver, string $body, array $headers): PaymentResult
    {
        $result = $this->driver($driver)->webhook($body, $headers);

        $this->events?->dispatch('payment.webhook', [$result]);
        if ($result->isFinal()) {
            $this->events?->dispatch('payment.finished', [$result]);
        }

        return $result;
    }

    private function resolve(string $name): PaymentDriverContract
    {
        $config = (array) ($this->config[$name] ?? []);

        if (isset($this->custom[$name])) {
            return ($this->custom[$name])($config);
        }

        return match ($name) {
            'sandbox' => new SandboxDriver($config, $this->http),
            'mono' => new MonoDriver($config, $this->http),
            'nova', 'w4p', 'fondy' => new UnsupportedDriver($name),
            default => throw new UnknownDriverException("Неизвестный платёжный драйвер '{$name}'."),
        };
    }
}
