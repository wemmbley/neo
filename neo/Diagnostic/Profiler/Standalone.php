<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler {

use Throwable;

/**
 * Ранний старт xhprof для классического PHP (FPM, Apache, `php -S`): вызывается из public/index.php
 * ДО загрузки фреймворка, чтобы профиль охватил весь запрос.
 *
 *   require_once $root . '/neo/Diagnostic/Profiler/Standalone.php';
 *   \Neo\Diagnostic\Profiler\Standalone::boot($root);
 *
 * Читает из окружения / .env два ключа: APP_PROFILER (включён ли профилировщик вообще) и PROFILER_DEEP:
 *   off     xhprof не запускается сам; только вручную через profiler()->deep();
 *   armed   (по умолчанию) только для роутов, которые взвёл администратор (вкладка «Профилировщик»);
 *   always  для каждого запроса (только для разработки: xhprof замедляет приложение в разы).
 *
 * Любой сбой тут не должен ронять запрос: ошибка запоминается и показывается на странице исключения.
 */
final class Standalone
{
    public static function boot(string $root): void
    {
        try {
            require_once __DIR__ . '/ProfilerException.php';
            require_once __DIR__ . '/Xhprof.php';
            require_once __DIR__ . '/Arms.php';

            $env = self::env($root, ['APP_PROFILER', 'PROFILER_DEEP', 'PROFILER_PATH']);

            if (!filter_var($env['APP_PROFILER'] ?? false, FILTER_VALIDATE_BOOL)) {
                return;
            }

            $mode = strtolower(trim((string) ($env['PROFILER_DEEP'] ?? 'armed')));
            $mode = match (true) {
                in_array($mode, ['1', 'true', 'on', 'always', 'yes'], true) => 'always',
                in_array($mode, ['0', 'false', 'off', 'no', ''], true) => 'off',
                default => 'armed',
            };

            if ($mode === 'off') {
                return;
            }

            if ($mode === 'armed') {
                $dir = self::dir($root, (string) ($env['PROFILER_PATH'] ?? ''));
                $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

                if (!Arms::match($dir, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path)) {
                    return;
                }
            }

            Xhprof::start($mode);
        } catch (Throwable $e) {
            class_exists(Xhprof::class, false) && Xhprof::fail($e->getMessage());
        }
    }

    /** APP_PROFILER из окружения или .env: для случаев, когда конфиг ещё не загружен. */
    public static function enabled(?string $root = null): bool
    {
        $root ??= dirname(__DIR__, 3);

        return filter_var(self::env($root, ['APP_PROFILER'])['APP_PROFILER'] ?? false, FILTER_VALIDATE_BOOL);
    }

    public static function dir(string $root, string $configured = ''): string
    {
        $configured = trim($configured) === '' ? 'app/Storage/Profiler' : trim($configured);
        $absolute = str_starts_with($configured, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $configured) === 1;

        return $absolute ? $configured : rtrim($root, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $configured);
    }

    /**
     * Значения из переменных окружения, а если их нет, из .env (без разбора всего файла).
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    private static function env(string $root, array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

            if (is_string($value)) {
                $out[$key] = $value;
            }
        }

        if (count($out) === count($keys)) {
            return $out;
        }

        $file = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . '.env';
        $text = is_file($file) ? (string) @file_get_contents($file) : '';

        foreach ($keys as $key) {
            if (isset($out[$key]) || $text === '') {
                continue;
            }

            if (preg_match('/^[ \t]*' . preg_quote($key, '/') . '[ \t]*=[ \t]*(.*)$/m', $text, $m) === 1) {
                $value = trim($m[1]);

                if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                    $value = trim(substr($value, 1, (int) strrpos($value, $value[0]) - 1));
                } else {
                    $value = trim((string) preg_replace('/[ \t]+#.*$/', '', $value));
                }

                $out[$key] = $value;
            }
        }

        return $out;
    }
}
}

/*
 * profiler() доступен сразу после подключения этого файла, ещё до загрузки ядра (public/index.php).
 * Когда ядро загрузится, его helpers.php увидит готовую функцию и ничего не переопределит.
 */
namespace {
    if (!function_exists('profiler')) {
        function profiler(): \Neo\Diagnostic\Profiler\Profiler
        {
            foreach (['ProfilerException', 'Xhprof', 'Arms', 'Standalone', 'Profiler'] as $file) {
                require_once __DIR__ . '/' . $file . '.php';
            }

            return \Neo\Diagnostic\Profiler\Profiler::instance();
        }
    }
}
