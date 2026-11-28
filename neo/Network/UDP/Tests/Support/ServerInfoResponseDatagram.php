<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Tests\Support;

use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Datagram;

final class ServerInfoResponseDatagram extends BinarySchema
{
    public function define(): Datagram
    {
        return Datagram::create(function (Datagram $datagram) {
            $datagram->uint8('password');
            $datagram->uint16('players');
            $datagram->uint16('max_players');
            $datagram->string('hostname', length: 'uint32');
            $datagram->string('gamemode', length: 'uint32');
            $datagram->string('language', length: 'uint32');
        });
    }
}
