<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Facades;

use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;
use Neo\Network\UDP\Client\UdpClient;
use Neo\Network\UDP\Client\UdpResponse;

/**
 * @method static UdpResponse|null request(string $address, string|array $schema, array $payload = [], ?int $timeout = null, ?int $retries = null)
 *
 * @see UdpClient
 */
#[FacadeOf(UdpClient::class)]
class Udp extends Facade {}
