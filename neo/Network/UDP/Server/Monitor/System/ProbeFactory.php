<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\System;

/**
 * Выбирает источник системных метрик по ОС (`app.os`: unix или win). Класс другой ОС не загружается:
 * автозагрузчик ленивый, поэтому Windows-код на Linux не читается и не выполняется.
 */
final class ProbeFactory
{
    public static function make(string $os): SystemProbe
    {
        if ($os === 'win') {
            return new WindowsProbe();
        }

        return ProcfsProbe::supported() ? new ProcfsProbe() : new NullProbe();
    }
}
