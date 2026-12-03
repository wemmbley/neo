<?php

declare(strict_types=1);

namespace Neo\Network\Http\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Runtime\Lifecycle;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Http\HttpKernel;
use Neo\Network\Http\Server\Socket\Connection;
use Neo\Network\Http\Server\Socket\KernelHandler;
use Neo\Network\Http\Server\Socket\ParsedRequest;
use Neo\Network\Http\Server\Socket\SocketServer;
use Neo\Network\Http\Server\Socket\StaticFiles;
use Neo\Network\Http\Server\Socket\WorkerPool;
use Neo\Security\Ddos\GateFactory;
use Throwable;

/**
 * Синхронный HTTP-сервер на сокетах PHP: работает везде (Linux, Windows), расширения не нужны.
 *
 *   php cli serve                         сервер разработки, воркеры через fork, где доступен pcntl
 *   php cli serve --workers=1             один процесс
 *   php cli serve:swoole                  асинхронный сервер на Swoole
 *   php cli serve:monitor                 демон мониторинга (дашборд и SSE)
 *
 * Запросы одного воркера обрабатываются по очереди; между запросами состояние сбрасывает Lifecycle.
 * Статика из public/ отдаётся самим сервером.
 */
class ServeCommand extends Command
{
    protected string $signature = 'serve {--host=127.0.0.1 : Адрес} {--port=8000 : Порт} {--workers= : Число процессов (по умолчанию 4 на Linux с pcntl, иначе 1)} {--quiet-log : Не печатать access-лог} {--no-static : Не отдавать статику из public/} {--swoole : Устарело, используйте serve:swoole}';

    protected string $description = 'Запускает синхронный HTTP-сервер (сокеты PHP) для разработки';

    public function handle(): int
    {
        if ($this->option('swoole')) {
            $this->error('Опция --swoole убрана: используйте `php cli serve:swoole`.');

            return self::INVALID;
        }

        $host = (string) $this->option('host');
        $port = (int) $this->option('port');

        if ($port < 1 || $port > 65535) {
            $this->error("Некорректный порт: {$port}.");

            return self::INVALID;
        }

        $canFork = WorkerPool::supported();
        $requested = $this->option('workers');
        $workers = $requested !== null && $requested !== '' ? max(1, (int) $requested) : ($canFork ? 4 : 1);

        if ($workers > 1 && !$canFork) {
            $this->warn('Несколько воркеров недоступны (нужен pcntl и не Windows): запускаю один процесс.');
            $workers = 1;
        }

        $lifecycle = kernel(Lifecycle::class);
        $loop = new StreamLoop();

        # Цикл доступен хукам воркера (Lifecycle): мониторинг копит на его таймерах агрегаты вместо пакета на запрос.
        kernel(ServiceContainer::class)->instance(StreamLoop::class, $loop);
        $static = $this->option('no-static') ? null : new StaticFiles(base_path('public'));
        # Несколько процессов делят счётчики через файлы (DDOS_STORE=auto), один процесс может держать их в памяти.
        try {
            $gate = GateFactory::make(base_path());
        } catch (Throwable $e) {
            $this->warn('DDoS-гейт выключен: ' . $e->getMessage());
            $gate = null;
        }

        $handler = new KernelHandler(kernel(HttpKernel::class), $lifecycle, $static, $host, $port, $gate);
        $quiet = (bool) $this->option('quiet-log');

        $handler->onError(static function (Throwable $e): void {
            error_log('[serve] ' . $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        });

        $server = new SocketServer(
            $loop,
            static function (ParsedRequest $request, Connection $connection) use ($handler, $quiet): void {
                $started = microtime(true);

                $handler($request, $connection);

                if (!$quiet) {
                    fwrite(STDOUT, sprintf(
                        "[%s] %s:%d %s %s -> %d (%.1f ms)\n",
                        date('H:i:s'),
                        $connection->remoteAddress,
                        $connection->remotePort,
                        $request->method,
                        $request->target,
                        $connection->status(),
                        (microtime(true) - $started) * 1000,
                    ));
                }
            },
            ['host' => $host, 'port' => $port, 'name' => 'Neo'],
        );

        try {
            $server->listen(); # порт занимается до fork: ошибка видна сразу
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Neo (sync, сокеты): http://{$host}:{$port}  (процессов: {$workers}, Ctrl+C для остановки)");

        $run = static function () use ($server, $loop, $lifecycle): void {
            if (function_exists('pcntl_async_signals')) {
                pcntl_async_signals(true);
                pcntl_signal(SIGINT, static fn () => $server->stop(), false);
                pcntl_signal(SIGTERM, static fn () => $server->stop(), false);
            }

            $lifecycle->workerStart();
            $loop->run();
            $lifecycle->workerExit();
            $lifecycle->workerStop();
        };

        if ($workers === 1) {
            $run();

            return self::SUCCESS;
        }

        return (new WorkerPool($workers))->run($run);
    }
}
