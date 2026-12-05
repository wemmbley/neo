<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

use Throwable;

/**
 * Тонкая обёртка над расширением xhprof (или tideways_xhprof): проверка, старт, остановка.
 *
 * Класс не зависит от остального фреймворка и подключается руками из {@see Standalone}
 * ещё до автозагрузки, чтобы профиль охватил весь запрос, включая загрузку ядра.
 */
final class Xhprof
{
    /** Расширения по приоритету: префикс функций и констант. */
    private const array DRIVERS = ['xhprof', 'tideways_xhprof'];

    private static bool $running = false;

    /** @var array<string, array<string, int|float>>|null */
    private static ?array $captured = null;

    private static string $origin = '';

    private static ?string $error = null;

    private static ?string $driver = null;

    /**
     * Что установлено и работает ли.
     *
     * @return array{available: bool, driver: ?string, version: ?string, code: int, problem: ?string}
     */
    public static function status(): array
    {
        foreach (self::DRIVERS as $driver) {
            $loaded = extension_loaded($driver);
            $missing = [];

            foreach (['_enable', '_disable'] as $suffix) {
                if (!function_exists($driver . $suffix)) {
                    $missing[] = $driver . $suffix . '()';
                }
            }

            if ($missing === []) {
                return [
                    'available' => true,
                    'driver' => $driver,
                    'version' => phpversion($driver) ?: null,
                    'code' => 0,
                    'problem' => null,
                ];
            }

            if ($loaded) {
                $e = ProfilerException::functionMissing($driver, $missing);

                return ['available' => false, 'driver' => $driver, 'version' => phpversion($driver) ?: null, 'code' => $e->getCode(), 'problem' => $e->getMessage()];
            }
        }

        $e = ProfilerException::extensionMissing();

        return ['available' => false, 'driver' => null, 'version' => null, 'code' => $e->getCode(), 'problem' => $e->getMessage()];
    }

    /** @throws ProfilerException если расширения нет или в нём нет нужной функции */
    public static function ensure(): string
    {
        $status = self::status();

        if (!$status['available']) {
            throw match ($status['code']) {
                ProfilerException::FUNCTION_MISSING => new ProfilerException((string) $status['problem'], ProfilerException::FUNCTION_MISSING),
                default => ProfilerException::extensionMissing(),
            };
        }

        return self::$driver = (string) $status['driver'];
    }

    /**
     * Запускает сбор. Повторный вызов при запущенном профиле ничего не делает.
     *
     * @throws ProfilerException
     */
    public static function start(string $origin = 'manual'): void
    {
        if (self::$running) {
            return;
        }

        $driver = self::ensure();

        $cpu = self::flag($driver, 'CPU');
        $memory = self::flag($driver, 'MEMORY');

        try {
            ($driver . '_enable')($cpu | $memory);
        } catch (Throwable $e) {
            self::$error = $e->getMessage();

            throw ProfilerException::startFailed($e->getMessage());
        }

        self::$running = true;
        self::$captured = null;
        self::$origin = $origin;
        self::$error = null;
    }

    public static function running(): bool
    {
        return self::$running;
    }

    /** Данные уже остановленного профиля (после stop()), иначе null. */
    public static function data(): ?array
    {
        return self::$captured;
    }

    /**
     * Останавливает сбор и запоминает сырые данные (повторные вызовы возвращают их же).
     *
     * @return array<string, array<string, int|float>>
     */
    public static function stop(): array
    {
        if (!self::$running) {
            return self::$captured ?? [];
        }

        self::$running = false;

        $raw = (self::$driver . '_disable')();

        return self::$captured = is_array($raw) ? $raw : [];
    }

    /** Откуда стартовал профиль: always, armed, manual. */
    public static function origin(): string
    {
        return self::$origin;
    }

    /** Ошибка автоматического старта (конфиг просил профиль, а расширения нет). */
    public static function error(): ?string
    {
        return self::$error;
    }

    public static function fail(string $message): void
    {
        self::$error = $message;
    }

    public static function driver(): ?string
    {
        return self::$driver ?? self::status()['driver'];
    }

    /** Забыть всё (между запросами долгоживущего процесса, тесты). */
    public static function reset(): void
    {
        self::$running = false;
        self::$captured = null;
        self::$origin = '';
        self::$error = null;
    }

    private static function flag(string $driver, string $name): int
    {
        $constant = strtoupper($driver) . '_FLAGS_' . $name;

        return defined($constant) ? (int) constant($constant) : 0;
    }
}
