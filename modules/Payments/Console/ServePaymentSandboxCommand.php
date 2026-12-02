<?php

declare(strict_types=1);

namespace Modules\Payments\Console;

use Modules\Payments\Server\PaymentSandboxServer;
use Neo\Foundation\Console\Commands\Command;
use Throwable;

final class ServePaymentSandboxCommand extends Command
{
    protected string $signature = 'serve:payment-sandbox {--host= : Адрес прослушивания} {--port= : Порт песочницы}';
    protected string $description = 'Запускает локальный HTTP-сервер песочницы платежей';

    public function handle(): int
    {
        $config = (array) config('payments.sandbox', []);
        $host = (string) ($this->option('host') ?: ($config['host'] ?? '127.0.0.1'));
        $port = (int) ($this->option('port') ?: ($config['port'] ?? 9953));

        if ($port < 1 || $port > 65535) {
            $this->error('Некорректный порт.');
            return self::INVALID;
        }

        try {
            $server = new PaymentSandboxServer(['host' => $host, 'port' => $port]);
            $this->info("Payment Sandbox: http://{$host}:{$port} (Ctrl+C для остановки)");
            $server->start();
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
