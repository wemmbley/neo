<?php

use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Kernel\Kernel;

/**
 * Kernel или объект из контейнера: `kernel()`, `kernel(Router::class)`.
 *
 * @param array<string, mixed> $parameters
 */
if (!function_exists('kernel')) {
    function kernel(
        ?string $abstract = null,
        array $parameters = []
    ): mixed
    {
        $kernel = Kernel::getInstance();

        return $abstract === null ? $kernel : $kernel->make($abstract, $parameters);
    }
}

/**
 * Корневая директория проекта или путь внутри неё.
 */
if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        return Kernel::getInstance()->basePath($path);
    }
}

/**
 * Профилировщик (включается APP_PROFILER=true, config profiler.enabled).
 *
 *     profiler()->deep();     // перейти в режим xhprof; без расширения или функции бросает ProfilerException
 *     profiler()->stats();    // числа резолвов контейнера
 *     profiler()->report();   // отчёт текущего режима (дерево вызовов, таблица)
 *     profiler()->dump();     // то же через dd()
 *
 * Страница исключения и вкладка «Профилировщик» админки показывают то же самое графом.
 */
if (!function_exists('profiler')) {
    function profiler(): \Neo\Diagnostic\Profiler\Profiler
    {
        return \Neo\Diagnostic\Profiler\Profiler::instance();
    }
}

if (!function_exists('event')) {
    /** `event(new PriceChanged($p))`, `event('user.created', [$user])`. */
    function event(string|object $event, mixed $payload = [], bool $halt = false): mixed
    {
        return kernel(Dispatcher::class)->dispatch($event, $payload, $halt);
    }
}

