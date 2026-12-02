<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Facades;

use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;
use Neo\Network\Broker\BrokerManager;

/**
 * @method static string push(string $queue, string $payload, int $delay = 0)
 * @method static int publish(string $topic, string $payload)
 * @method static array stats()
 * @method static bool ping()
 * @method static \Neo\Network\Broker\BrokerClient client(bool $persistent = false)
 */
#[FacadeOf(BrokerManager::class)]
class Broker extends Facade {}
