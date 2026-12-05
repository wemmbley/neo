<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

use RuntimeException;

/**
 * Профилировщик не может выполнить запрошенное: выключен, нет расширения, нет нужной функции.
 * Код указывает причину, сообщение объясняет, что сделать.
 */
final class ProfilerException extends RuntimeException
{
    public const int DISABLED = 1;

    public const int EXTENSION_MISSING = 2;

    public const int FUNCTION_MISSING = 3;

    public const int START_FAILED = 4;

    public const int UNSUPPORTED_RUNTIME = 5;

    public static function disabled(): self
    {
        return new self(
            'Профилировщик выключен: поставьте APP_PROFILER=true в .env (config profiler.enabled), '
            . 'иначе profiler()->deep() не может запуститься.',
            self::DISABLED,
        );
    }

    public static function extensionMissing(): self
    {
        return new self(
            'Расширение xhprof не найдено (не загружено ни xhprof, ни tideways_xhprof). '
            . 'Установите его: `pecl install xhprof`, добавьте `extension=xhprof` в php.ini, '
            . 'перезапустите PHP и проверьте командой `php -m | grep xhprof`.',
            self::EXTENSION_MISSING,
        );
    }

    /** @param list<string> $missing */
    public static function functionMissing(string $extension, array $missing): self
    {
        return new self(
            sprintf(
                'Расширение %s загружено, но нужные функции недоступны: %s. '
                . 'Проверьте версию расширения (нужна сборка с xhprof_enable/xhprof_disable) '
                . 'и список disable_functions в php.ini.',
                $extension,
                implode(', ', $missing),
            ),
            self::FUNCTION_MISSING,
        );
    }

    public static function startFailed(string $reason): self
    {
        return new self('Не удалось запустить xhprof: ' . $reason, self::START_FAILED);
    }

    public static function unsupportedRuntime(): self
    {
        return new self(
            'Глубокий режим недоступен в Swoole-воркере: xhprof глобален для процесса, '
            . 'а запросы идут параллельно, поэтому профиль смешался бы. Запустите приложение через PHP-FPM или `php -S`.',
            self::UNSUPPORTED_RUNTIME,
        );
    }
}
