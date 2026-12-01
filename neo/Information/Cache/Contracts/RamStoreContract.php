<?php

declare(strict_types=1);

namespace Neo\Information\Cache\Contracts;

/**
 * Метка: стор лежит в оперативной памяти и общий для всех процессов (демон Memory, Redis).
 * Если такой стор стоит по умолчанию и CACHE_ENABLED=true, Neo переносит в него свой внутренний кэш:
 * скомпилированные Blade-шаблоны (View), скомпилированные маршруты (Route) и планы сборки Container (Kernel).
 */
interface RamStoreContract {}
