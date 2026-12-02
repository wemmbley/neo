<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Exception;

use Throwable;

/** Собирает безопасные для HTML-рендера данные об исключении и полном стектрейсе. */
final class ExceptionTrace
{
    /** @return array<string, mixed> */
    public static function from(Throwable $exception): array
    {
        $frames = [];
        $exceptions = [];
        $current = $exception;
        $exceptionIndex = 0;
        $frameId = 0;

        while ($current !== null) {
            $exceptions[] = [
                'class' => $current::class,
                'message' => $current->getMessage(),
                'file' => $current->getFile(),
                'line' => $current->getLine(),
                'index' => $exceptionIndex,
            ];

            $frames[] = self::frame(
                ++$frameId,
                $exceptionIndex === 0 ? 'origin' : 'previous',
                $exceptionIndex === 0 ? 'Exception origin' : 'Previous exception origin',
                $current->getFile(),
                $current->getLine(),
                $exceptionIndex === 0 ? '' : $current::class . ': ' . $current->getMessage(),
            );

            foreach ($current->getTrace() as $index => $trace) {
                $file = isset($trace['file']) ? (string) $trace['file'] : '[internal]';
                $line = isset($trace['line']) ? (int) $trace['line'] : 0;
                $call = self::callName($trace);

                $frames[] = self::frame(
                    ++$frameId,
                    'trace',
                    sprintf('#%d · %s', $index, $call),
                    $file,
                    $line,
                    $exceptionIndex === 0 ? '' : $current::class . ': ' . $current->getMessage(),
                );
            }

            $current = $current->getPrevious();
            $exceptionIndex++;
        }

        return [
            'class' => $exception::class,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'exceptions' => $exceptions,
            'frames' => $frames,
            'frame_count' => count($frames),
        ];
    }

    /** @param array<string, mixed> $trace
     */
    private static function callName(array $trace): string
    {
        $name = '';

        if (isset($trace['class'])) {
            $name .= $trace['class'] . ($trace['type'] ?? '::');
        }

        $name .= $trace['function'] ?? '{main}';

        return $name . '()';
    }

    /** @return array<string, mixed> */
    private static function frame(
        int $id,
        string $kind,
        string $title,
        string $file,
        int $line,
        string $context,
    ): array {
        $source = self::source($file, $line);

        return [
            'id' => $id,
            'kind' => $kind,
            'title' => $title,
            'file' => $file,
            'line' => $line,
            'context' => $context,
            'code' => $source['code'],
            'start' => $source['start'],
            'has_source' => $source['code'] !== '',
        ];
    }

    /** @return array{code: string, start: int} */
    private static function source(string $file, int $line): array
    {
        if ($line < 1 || !is_file($file) || !is_readable($file)) {
            return ['code' => '', 'start' => max(1, $line)];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false || $lines === []) {
            return ['code' => '', 'start' => max(1, $line)];
        }

        $total = count($lines);
        $start = max(1, $line - 7);
        $end = min($total, $line + 7);
        $excerpt = array_slice($lines, $start - 1, $end - $start + 1);
        $focusIndex = $line - $start;

        if (isset($excerpt[$focusIndex])) {
            $excerpt[$focusIndex] .= ' // [tl! focus]';
        }

        return ['code' => implode("\n", $excerpt), 'start' => $start];
    }
}
