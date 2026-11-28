<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Client;

use Neo\Foundation\Runtime\Swoole\SwooleApi;
use Neo\Network\UDP\Address;

/**
 * Выбирает транспорт в момент вызова: внутри корутины Swoole корутинный сокет,
 * во всех остальных случаях блокирующий. Один и тот же UdpClient годится и для
 * `php index.php`, и для `php cli serve --swoole`.
 */
final class AutoTransport implements UdpTransport
{
    private ?UdpTransport $stream = null;

    private ?UdpTransport $swoole = null;

    public function exchange(Address $to, string $payload, int $timeoutMs, bool $expectResponse = true): ?string
    {
        $transport = SwooleApi::inCoroutine()
            ? ($this->swoole ??= new SwooleTransport())
            : ($this->stream ??= new StreamTransport());

        return $transport->exchange($to, $payload, $timeoutMs, $expectResponse);
    }
}
