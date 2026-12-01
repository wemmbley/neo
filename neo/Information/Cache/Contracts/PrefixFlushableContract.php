<?php

declare(strict_types=1);

namespace Neo\Information\Cache\Contracts;

interface PrefixFlushableContract
{
    /**
     * Удалить все ключи, чьё имя (без префикса стора) начинается с $prefix.
     * Возвращает число удалённых.
     */
    public function flushPrefix(string $prefix): int;
}
