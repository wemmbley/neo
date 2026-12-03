<?php

declare(strict_types=1);

namespace Modules\Payment;

use Modules\Payment\Console\ServePaymentSandboxCommand;
use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Network\Http\Client\Factory;

/**
 * Платежи. Добавить в `app.providers` после HttpServiceProvider, HttpClientServiceProvider,
 * EventServiceProvider и ViewServiceProvider.
 */
final class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'payment');
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/Payment.php')], 'payment');

        $this->singleton(PaymentManager::class, static fn (ServiceContainer $container): PaymentManager => new PaymentManager(
            (array) config('payment', []),
            $container->make(Factory::class),
            $container->make(Dispatcher::class),
        ));

        # Роутер читает файлы маршрутов в boot() HttpServiceProvider, поэтому подключаем их здесь.
        $this->loadRoutes(__DIR__ . '/routes.php');

        $this->commands([ServePaymentSandboxCommand::class]);

        # Страница оплаты песочницы: view('payment::sandbox.invoice'). Именно в register(): консольная команда
        # стартует без boot(), а песочница живёт в CLI.
        if (config('view.namespaces.payment') === null) {
            config(['view.namespaces.payment' => __DIR__ . '/Views']);
        }
    }
}
