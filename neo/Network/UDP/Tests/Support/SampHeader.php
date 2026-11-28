<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Tests\Support;

use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Datagram;

final class SampHeader extends BinarySchema
{
    public function define(): Datagram
    {
        return Datagram::create(function (Datagram $datagram) {
            $datagram->constant('signature', 'SAMP');
            $datagram->bytes('ip', 4);
            $datagram->uint16('port');
            $datagram->uint8('opcode');
        });
    }
}
