<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue\Facades;

use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;
use Neo\Foundation\Queue\QueueManager;

/**
 * @method static \Neo\Foundation\Queue\Drivers\QueueDriver connection(?string $name = null)
 * @method static string|int dispatch(\Neo\Foundation\Queue\Job $job)
 * @method static string|int push(\Neo\Foundation\Queue\Job $job, ?string $queue = null, ?string $connection = null)
 * @method static string|int later(int|\DateInterval|\DateTimeInterface $delay, \Neo\Foundation\Queue\Job $job)
 * @method static void runNow(\Neo\Foundation\Queue\Job $job)
 * @method static \Neo\Foundation\Queue\FailedJobRepository failed()
 * @method static QueueManager extend(string $driver, \Closure $factory)
 */
#[FacadeOf(QueueManager::class)]
class Queue extends Facade {}
