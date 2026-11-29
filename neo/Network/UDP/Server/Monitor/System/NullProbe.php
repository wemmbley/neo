<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\System;

/** Заглушка для ОС без поддерживаемого источника метрик: дашборд покажет только метрики приложения. */
final class NullProbe implements SystemProbe
{
    public function name(): string
    {
        return 'none';
    }

    public function sample(array $pids): array
    {
        return ['cpu' => null, 'cores' => [], 'mem' => null, 'load' => null, 'procs' => [], 'top' => []];
    }

    public function close(): void {}
}
