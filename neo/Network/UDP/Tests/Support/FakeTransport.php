<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Tests\Support;

use Neo\Network\UDP\Address;
use Neo\Network\UDP\Client\UdpTransport;
use Throwable;

/** Транспорт без сети: запоминает отправленное и отдаёт заранее заготовленные ответы. */
final class FakeTransport implements UdpTransport
{
    /** @var list<array{to: string, payload: string, timeout: int, expect: bool}> */
    public array $sent = [];

    /** @param list<string|Throwable|null> $replies */
    public function __construct(private array $replies = []) {}

    public function exchange(Address $to, string $payload, int $timeoutMs, bool $expectResponse = true): ?string
    {
        $this->sent[] = ['to' => (string) $to, 'payload' => $payload, 'timeout' => $timeoutMs, 'expect' => $expectResponse];

        $reply = array_shift($this->replies);

        if ($reply instanceof Throwable) {
            throw $reply;
        }

        return $expectResponse ? $reply : null;
    }
}
