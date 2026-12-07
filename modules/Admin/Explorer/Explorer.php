<?php

declare(strict_types=1);

namespace Modules\Admin\Explorer;

/**
 * Реестр проводников: ключ => класс провайдера. Модуль регистрирует свой провайдер в boot():
 *
 *     Explorer::register('media', MediaProvider::class);
 *
 * Проводник открывается по /{admin}/explorer/{ключ}. Ссылку на него в меню даёт обычный пункт:
 * MenuItem::make('Медиа')->url(Explorer::url('media'))->icon('images').
 */
final class Explorer
{
    /** @var array<string, class-string<Provider>> */
    private static array $providers = [];

    /** @param class-string<Provider> $provider */
    public static function register(string $key, string $provider): void
    {
        self::$providers[$key] = $provider;
    }

    public static function has(string $key): bool
    {
        return isset(self::$providers[$key]);
    }

    public static function provider(string $key): ?Provider
    {
        $class = self::$providers[$key] ?? null;

        return $class === null ? null : new $class();
    }

    /** Адрес проводника в админке. */
    public static function url(string $key): string
    {
        return '/' . trim((string) config('admin.url', 'admin'), '/') . '/explorer/' . $key;
    }

    /** Забыть все провайдеры (тесты). */
    public static function reset(): void
    {
        self::$providers = [];
    }
}
