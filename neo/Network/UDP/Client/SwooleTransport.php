<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Client;

use Neo\Foundation\Runtime\Swoole\SwooleApi;
use Neo\Network\UDP\Address;
use Neo\Network\UDP\Exceptions\UdpException;
use Neo\Network\UDP\Exceptions\UdpTimeoutException;

/**
 * Swoole / OpenSwoole: корутинный UDP-клиент. Пока ждём ответ, воркер обслуживает другие
 * запросы. Работает только внутри корутины (AutoTransport это проверяет).
 */
final class SwooleTransport implements UdpTransport
{
    /** errCode «таймаут» у корутинного клиента (ETIMEDOUT, Linux). */
    private const int ETIMEDOUT = 110;

    public function exchange(Address $to, string $payload, int $timeoutMs, bool $expectResponse = true): ?string
    {
        $class = SwooleApi::cls('Coroutine\Client');
        $type = SwooleApi::constant($to->isIpv6() ? 'SOCK_UDP6' : 'SOCK_UDP');
        $timeout = max(0.001, $timeoutMs / 1000);

        $client = new $class($type);

        try {
            if (!$client->connect($to->host, $to->port, $timeout)) {
                throw new UdpException("UDP-сокет к {$to} не создан: {$client->errMsg} ({$client->errCode}).");
            }

            if ($client->send($payload) !== strlen($payload)) {
                throw new UdpException("Не удалось отправить датаграмму на {$to}: {$client->errMsg}.");
            }

            if (!$expectResponse) {
                return null;
            }

            $data = $client->recv($timeout);

            if ($data === false || $data === '') {
                if ($client->errCode === self::ETIMEDOUT || $client->errCode === 0) {
                    throw new UdpTimeoutException("Нет ответа от {$to} за {$timeoutMs} мс.");
                }

                throw new UdpException("Ответ от {$to} не получен: {$client->errMsg} ({$client->errCode}).");
            }

            return (string) $data;
        } finally {
            $client->close();
        }
    }
}
