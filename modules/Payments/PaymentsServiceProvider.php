<?php

declare(strict_types=1);

namespace Modules\Payments;

use Modules\Payments\Console\ServePaymentSandboxCommand;
use Neo\Foundation\Kernel\ServiceProvider;

final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'payments');
        $this->singleton(PaymentManager::class, static fn ($container): PaymentManager => new PaymentManager(
            (array) config('payments', []),
            $container->make(\Neo\Foundation\Kernel\Events\Dispatcher::class),
        ));
        $this->commands([ServePaymentSandboxCommand::class]);
    }
}
