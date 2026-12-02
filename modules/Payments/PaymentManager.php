<?php

declare(strict_types=1);

namespace Modules\Payments;

use Modules\Payments\Contracts\PaymentDriverContract;
use Modules\Payments\DTO\PaymentRequest;
use Modules\Payments\DTO\PaymentResult;
use Modules\Payments\Drivers\MonoDriver;
use Modules\Payments\Drivers\SandboxDriver;
use Modules\Payments\Drivers\UnsupportedDriver;
use Modules\Payments\Exceptions\PaymentException;
use Neo\Foundation\Kernel\Events\Dispatcher;

final class PaymentManager
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config, private readonly ?Dispatcher $events = null) {}

    /** Создаёт запрос с валютой и URL по умолчанию из payments-конфига.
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

    public function driver(?string $name = null): PaymentDriverContract
    {
        $name = strtolower($name ?: (string) ($this->config['driver'] ?? 'sandbox'));
        $driver = match ($name) {
            'sandbox' => new SandboxDriver((array) ($this->config['sandbox'] ?? [])),
            'mono' => new MonoDriver((array) ($this->config['mono'] ?? [])),
            'nova', 'w4p', 'fondy' => new UnsupportedDriver($name),
            default => throw new PaymentException("Неизвестный платёжный драйвер '{$name}'."),
        };

        return $driver;
    }

    public function pay(PaymentRequest $request, ?string $driver = null): PaymentResult
    {
        $result = $this->driver($driver)->pay($request);
        $this->events?->dispatch('payment.created', [$request, $result]);

        return $result;
    }
}
