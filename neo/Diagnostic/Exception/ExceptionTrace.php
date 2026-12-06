<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Exception;

use Throwable;

/**
 * Собирает безопасные для HTML-рендера данные об исключении, его предыдущих исключениях и стектрейсе.
 *
 * Для каждого исключения цепочки свой список кадров (frames): кадр 0 — место броска, дальше стек вызовов.
 * Кадр помечен происхождением: app (ваш код), framework (neo/) или internal (внутренняя функция PHP).
 */
final class ExceptionTrace
{
    private const int CONTEXT_LINES = 10;

    private const int MAX_LINE_LENGTH = 400;

    /** @return array<string, mixed> */
    public static function from(Throwable $exception): array
    {
        $base = self::base();
        $exceptions = [];
        $frameId = 0;
        $current = $exception;
        $index = 0;

        while ($current !== null) {
            $frames = [];

            $frames[] = self::frame(
                ++$frameId,
                0,
                $index === 0 ? 'Место, где выброшено исключение' : 'Место, где выброшено предыдущее исключение',
                '',
                '',
                $current->getFile(),
                $current->getLine(),
                $base,
                true,
                [],
            );

            foreach ($current->getTrace() as $n => $trace) {
                $file = isset($trace['file']) ? (string) $trace['file'] : '';
                $class = isset($trace['class']) ? (string) $trace['class'] : '';
                $function = (string) ($trace['function'] ?? '{main}');
                $type = $class !== '' ? (string) ($trace['type'] ?? '::') : '';

                $frames[] = self::frame(
                    ++$frameId,
                    $n + 1,
                    $class . $type . $function . '()',
                    $class,
                    $function,
                    $file,
                    isset($trace['line']) ? (int) $trace['line'] : 0,
                    $base,
                    false,
                    self::args($trace['args'] ?? []),
                );
            }

            $focus = 0;

            foreach ($frames as $i => $frame) {
                if ($frame['origin'] === 'app') {
                    $focus = $i;
                    break;
                }
            }

            $exceptions[] = [
                'index' => $index,
                'class' => $current::class,
                'short' => self::short($current::class),
                'namespace' => self::namespace($current::class),
                'message' => $current->getMessage(),
                'code' => $current->getCode(),
                'file' => $current->getFile(),
                'rel' => self::relative($current->getFile(), $base),
                'line' => $current->getLine(),
                'previous' => $index > 0,
                'focus' => $focus,
                'frames' => $frames,
            ];

            $current = $current->getPrevious();
            $index++;
        }

        $first = $exceptions[0];

        return [
            'class' => $first['class'],
            'short' => $first['short'],
            'namespace' => $first['namespace'],
            'message' => $first['message'],
            'file' => $first['file'],
            'rel' => $first['rel'],
            'line' => $first['line'],
            'exceptions' => $exceptions,
            'frame_count' => array_sum(array_map(static fn (array $e): int => count($e['frames']), $exceptions)),
        ];
    }

    private static function base(): string
    {
        try {
            return str_replace('\\', '/', rtrim(base_path(), '/\\'));
        } catch (Throwable) {
            return '';
        }
    }

    private static function relative(string $file, string $base): string
    {
        $file = str_replace('\\', '/', $file);

        return $base !== '' && str_starts_with($file, $base . '/') ? substr($file, strlen($base) + 1) : $file;
    }

    private static function origin(string $file, string $base): string
    {
        if ($file === '') {
            return 'internal';
        }

        $file = str_replace('\\', '/', $file);

        if ($base === '' || !str_starts_with($file, $base . '/')) {
            return 'vendor';
        }

        return str_starts_with($file, $base . '/neo/') ? 'framework' : 'app';
    }

    private static function short(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }

    private static function namespace(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? '' : substr($class, 0, $pos + 1);
    }

    /** @return array<string, mixed> */
    private static function frame(int $id, int $number, string $call, string $class, string $function, string $file, int $line, string $base, bool $origin, array $args = []): array
    {
        $source = self::source($file, $line);

        return [
            'id' => $id,
            'n' => $number,
            'thrown' => $origin,
            'call' => $call,
            'class' => $class,
            'function' => $function,
            'file' => $file,
            'rel' => $file === '' ? '[internal]' : self::relative($file, $base),
            'line' => $line,
            'origin' => self::origin($file, $base),
            'code' => $source['code'],
            'start' => $source['start'],
            'has_source' => $source['code'] !== '',
            'args' => $args,
        ];
    }

    /**
     * Аргументы вызова только по типу и размеру: значения не показываются никогда (в них бывают пароли и токены).
     * Аргументов нет, если в php.ini стоит zend.exception_ignore_args=On (так по умолчанию в php.ini-production).
     *
     * @param mixed $args
     * @return list<string>
     */
    private static function args(mixed $args): array
    {
        if (!is_array($args)) {
            return [];
        }

        $out = [];

        foreach (array_slice($args, 0, 12) as $value) {
            $out[] = match (true) {
                $value === null => 'null',
                is_bool($value) => $value ? 'true' : 'false',
                is_int($value), is_float($value) => get_debug_type($value) . '(' . $value . ')',
                is_string($value) => 'string(' . strlen($value) . ')',
                is_array($value) => 'array(' . count($value) . ')',
                is_object($value) => $value::class,
                default => get_debug_type($value),
            };
        }

        count($args) > 12 && $out[] = '… +' . (count($args) - 12);

        return $out;
    }

    /** @return array{code: string, start: int} */
    private static function source(string $file, int $line): array
    {
        if ($file === '' || $line < 1 || !is_file($file) || !is_readable($file)) {
            return ['code' => '', 'start' => max(1, $line)];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false || $lines === []) {
            return ['code' => '', 'start' => max(1, $line)];
        }

        $start = max(1, $line - self::CONTEXT_LINES);
        $end = min(count($lines), $line + self::CONTEXT_LINES);
        $excerpt = array_map(
            static fn (string $text): string => mb_strlen($text) > self::MAX_LINE_LENGTH ? mb_substr($text, 0, self::MAX_LINE_LENGTH) . '…' : $text,
            array_slice($lines, $start - 1, $end - $start + 1),
        );

        return ['code' => implode("\n", $excerpt), 'start' => $start];
    }
}
