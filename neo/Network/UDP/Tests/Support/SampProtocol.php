<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Tests\Support;

use Neo\Network\UDP\Protocol\Protocol;

final class SampProtocol extends Protocol
{
    public function define(): void
    {
        $this->protocol->define('udp')
            ->endian('little')
            ->header(SampHeader::class)
            ->discriminate('opcode');
    }

    public function packets(): void
    {
        $this->protocol->packet->define('info', 0x69, fn ($p) => $p
            ->request(ServerInfoRequestDatagram::class)
            ->response(ServerInfoResponseDatagram::class));
    }
}
