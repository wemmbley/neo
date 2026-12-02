<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

use Closure;
use Neo\Foundation\Kernel\ServiceContainer;

/**
 * Подгружает описание расписания из файла (по умолчанию app/Console/schedule.php) один раз за процесс.
 * Файл возвращает функцию `function (Schedule $schedule): void` либо сам вызывает фасад Schedule.
 */
final class ScheduleDefinitions
{
    private bool $loaded = false;

    public function __construct(
        private readonly Schedule $schedule,
        private readonly ServiceContainer $container,
    ) {}

    public function load(): Schedule
    {
        if ($this->loaded) {
            return $this->schedule;
        }

        $this->loaded = true;
        $file = (string) config('schedule.file', '');

        if ($file !== '' && is_file($file)) {
            $definition = require $file;

            if ($definition instanceof Closure) {
                $this->container->call($definition, ['schedule' => $this->schedule]);
            }
        }

        return $this->schedule;
    }
}
