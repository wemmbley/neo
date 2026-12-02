<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule\Facades;

use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;
use Neo\Foundation\Schedule\Schedule as ScheduleService;

/**
 * @method static \Neo\Foundation\Schedule\Event command(string $command, array $arguments = [])
 * @method static \Neo\Foundation\Schedule\Event call(callable $callback, array $parameters = [])
 * @method static \Neo\Foundation\Schedule\Event job(\Neo\Foundation\Queue\Job|string $job, ?string $queue = null, ?string $connection = null)
 * @method static \Neo\Foundation\Schedule\Event exec(string $command)
 * @method static list<\Neo\Foundation\Schedule\Event> events()
 */
#[FacadeOf(ScheduleService::class)]
class Schedule extends Facade {}
