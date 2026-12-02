<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Server;

/**
 * Запрос pop с ожиданием: клиент «припаркован» до появления сообщения или до таймаута.
 */
final class Waiter
{
    /** @param list<string> $queues */
    public function __construct(
        public readonly ClientConnection $client,
        public readonly mixed $requestId,
        public readonly array $queues,
        public readonly float $deadline,
    ) {}
}
