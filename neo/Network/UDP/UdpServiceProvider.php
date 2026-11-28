<?php

declare(strict_types=1);

namespace Neo\Network\UDP;

use Neo\Foundation\Config\Config;
use Neo\Foundation\Kernel\DeferrableProviderContract;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Network\UDP\Client\AutoTransport;
use Neo\Network\UDP\Client\UdpClient;
use Neo\Network\UDP\Client\UdpTransport;

/**
 * UDP-клиент создаётся лениво: до первого обращения к UdpClient или UdpTransport
 * провайдер даже не инстанцируется.
 */
final class UdpServiceProvider extends ServiceProvider implements DeferrableProviderContract
{
    public static function provides(): array
    {
        return [UdpClient::class, UdpTransport::class];
    }

    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'udp');
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/Udp.php')], 'udp');

        # Транспорт сам выбирает сокет по рантайму, поэтому один на весь процесс.
        $this->singleton(UdpTransport::class, AutoTransport::class);

        $this->singleton(UdpClient::class, static function (ServiceContainer $c): UdpClient {
            /** @var Config $config */
            $config = $c->make(Config::class);

            return new UdpClient(
                $c->make(UdpTransport::class),
                (int) $config->get('udp.timeout', 3000),
                (int) $config->get('udp.retries', 1),
            );
        });
    }
}
