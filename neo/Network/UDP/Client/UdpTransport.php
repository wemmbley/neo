<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Client;

use Neo\Network\UDP\Address;
use Neo\Network\UDP\Exceptions\UdpException;
use Neo\Network\UDP\Exceptions\UdpTimeoutException;

/**
 * Как датаграмма уходит по сети. UdpClient ничего не знает про сокеты:
 * обычный PHP и Swoole отличаются только реализацией этого контракта.
 */
interface UdpTransport
{
    /**
     * Отправляет датаграмму и, если нужно, ждёт один ответ от того же адреса.
     *
     * @param int $timeoutMs Сколько ждать ответ, миллисекунды.
     * @return string|null Ответ, либо null, если `$expectResponse` выключен.
     *
     * @throws UdpTimeoutException Ответа нет в срок.
     * @throws UdpException        Сокет не создан, отправка или приём сорвались.
     */
    public function exchange(Address $to, string $payload, int $timeoutMs, bool $expectResponse = true): ?string;
}
