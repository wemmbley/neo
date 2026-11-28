<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Tests\Support;

use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Datagram;

final class ServerInfoRequestDatagram extends BinarySchema
{
    public function define(): Datagram
    {
        return Datagram::create(function (Datagram $datagram) {
        });
    }
}
