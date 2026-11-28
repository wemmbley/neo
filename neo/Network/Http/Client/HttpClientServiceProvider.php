<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client;

use Neo\Foundation\Config\Config;
use Neo\Foundation\Kernel\DeferrableProviderContract;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Foundation\Runtime\AsyncIO;
use Neo\Network\Http\Client\Transport\CurlTransport;
use Neo\Network\Http\Client\Transport\Transport;

/**
 * HTTP-клиент создаётся лениво: до первого обращения к Factory или Transport провайдер не инстанцируется.
 */
final class HttpClientServiceProvider extends ServiceProvider implements DeferrableProviderContract
{
    public static function provides(): array
    {
        return [Factory::class, Transport::class];
    }

    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'http_client');
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/HttpClient.php')], 'http_client');

        # Транспорт без состояния (handle создаётся на каждый запрос), поэтому один на процесс.
        $this->singleton(Transport::class, CurlTransport::class);

        $this->singleton(Factory::class, static function (ServiceContainer $c): Factory {
            /** @var Config $config */
            $config = $c->make(Config::class);

            return new Factory(
                $c->make(Transport::class),
                (array) $config->get('http_client', []),
                # AsyncIO берётся в момент вызова pool(): активный рантайм (Swoole или обычный) известен только тогда.
                static fn (array $tasks): array => $c->make(AsyncIO::class)->all($tasks),
            );
        });
    }
}
