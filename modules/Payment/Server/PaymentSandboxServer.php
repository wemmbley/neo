<?php

declare(strict_types=1);

namespace Modules\Payment\Server;

use Closure;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Http\Server\Socket\Connection;
use Neo\Network\Http\Server\Socket\ParsedRequest;
use Neo\Network\Http\Server\Socket\SocketServer;
use Neo\Presentation\View\View;
use Throwable;

/**
 * Локальный HTTP-сервер песочницы платежей. Отдельный процесс: к боевым драйверам, их токенам
 * и банкам доступа не имеет. Вся логика в {@see SandboxApp}, здесь только сокеты и журнал.
 */
final class PaymentSandboxServer
{
    private SocketServer $server;

    private StreamLoop $loop;

    /**
     * @param array{host?: string, port?: int, debug?: bool, public_url?: string, secret?: string, timeout?: float} $config
     * @param Closure(string, array<string, mixed>): string|null $render по умолчанию — движок шаблонов Neo
     * @param Closure(string): void|null $log
     */
    public function __construct(
        array $config,
        ?Closure $render = null,
        private readonly ?Closure $log = null,
    ) {
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 9953);

        $this->loop = new StreamLoop();

        $app = new SandboxApp(
            new InvoiceStore(),
            new WebhookSender($this->loop, (string) ($config['secret'] ?? '') ?: 'neo-sandbox', $log, (float) ($config['timeout'] ?? 5.0)),
            $render ?? static fn (string $view, array $data): string => View::render($view, $data),
            (bool) ($config['debug'] ?? false),
            (string) ($config['public_url'] ?? ('http://' . ($host === '0.0.0.0' ? '127.0.0.1' : $host) . ':' . $port)),
        );

        $this->server = new SocketServer($this->loop, function (ParsedRequest $request, Connection $connection) use ($app): void {
            $response = $app->handle($request->method, $request->path, $request->body, $request->header('host'));
            $connection->respond($response->status, $response->headers, $response->body);

            $this->log($request->method . ' ' . $request->path . ' → ' . $response->status);
        }, [
            'host' => $host,
            'port' => $port,
            'name' => 'Neo Payment Sandbox',
            'max_body' => 1024 * 1024,
        ]);

        $this->server->onError(function (Throwable $e): void {
            $this->log('ошибка: ' . $e::class . ': ' . $e->getMessage());
        });
    }

    /** Занимает порт и обслуживает запросы, пока процесс не остановят. */
    public function start(): void
    {
        $this->server->start();
    }

    private function log(string $message): void
    {
        if ($this->log !== null) {
            ($this->log)($message);
        }
    }
}
