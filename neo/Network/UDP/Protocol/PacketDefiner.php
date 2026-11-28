<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Protocol;

/**
 * Доступ `$this->protocol->packet->define('info', 0x69, fn ($p) => ...)`
 * из классового варианта протокола.
 */
final class PacketDefiner
{
    public function __construct(private readonly ProtocolDefinition $owner) {}

    /** @param (callable(Packet):mixed)|null $configure */
    public function define(string $name, int|string|null $key = null, ?callable $configure = null): ProtocolDefinition
    {
        return $this->owner->packet($name, $key, $configure);
    }
}
