<?php

declare(strict_types=1);

namespace Modules\Payment\Console;

use Modules\Payment\Server\PaymentSandboxServer;
use Neo\Foundation\Console\Commands\Command;
use Throwable;

final class ServePaymentSandboxCommand extends Command
{
    protected string $signature = 'serve:payment-sandbox {--host= : Адрес прослушивания} {--port= : Порт песочницы}';
    protected string $description = 'Запускает локальный HTTP-сервер песочницы платежей (только при APP_DEBUG=true)';

    public function handle(): int
    {
        if (!config('app.debug')) {
            $this->error('Песочница платежей запускается только при APP_DEBUG=true: она подтверждает оплату без денег.');

            return self::FAILURE;
        }

        $config = (array) config('payment.sandbox', []);
        $host = (string) ($this->option('host') ?: ($config['host'] ?? '127.0.0.1'));
        $port = (int) ($this->option('port') ?: ($config['port'] ?? 9953));

        if ($port < 1 || $port > 65535) {
            $this->error('Некорректный порт.');

            return self::INVALID;
        }

        try {
            $server = new PaymentSandboxServer(
                [
                    'host' => $host,
                    'port' => $port,
                    'debug' => true,
                    'secret' => (string) ($config['secret'] ?? ''),
                ],
                log: fn (string $message) => $this->line('[' . date('H:i:s') . '] ' . $message),
            );

            $this->info("Payment Sandbox: http://{$host}:{$port} (Ctrl+C для остановки)");
            $this->line('Страница оплаты: /payment/sandbox/invoice/{id}. Платежи хранятся в памяти и пропадают при перезапуске.');
            $server->start();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
