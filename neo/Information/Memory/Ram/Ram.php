<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Ram;

use Closure;
use Neo\Information\Cache\Contracts\CacheStoreContract;
use Throwable;

/**
 * Точка доступа к ОЗУ-кэшу Neo. Активен, только если CACHE_ENABLED=true и стор по умолчанию лежит в ОЗУ
 * (memory или redis). Тогда View, Route и Kernel хранят свои скомпилированные данные там, где их видят
 * все процессы, а не заново считают в каждом.
 *
 * Выключен = `Ram::store()` и `Ram::map()` возвращают null, накладных расходов нет.
 * Любая ошибка кэша гасится: ОЗУ-кэш никогда не ломает рендер или роутинг.
 */
final class Ram
{
    /** @var (Closure(): ?CacheStoreContract)|null */
    private static ?Closure $resolver = null;

    private static ?CacheStoreContract $store = null;

    private static bool $resolved = false;

    private static bool $resolving = false;

    /** @var array<string, RamMap> */
    private static array $maps = [];

    /**
     * @param (Closure(): ?CacheStoreContract)|null $resolver лениво отдаёт ОЗУ-стор или null; null — отключить
     */
    public static function activate(?Closure $resolver): void
    {
        self::reset();
        self::$resolver = $resolver;
    }

    public static function reset(): void
    {
        self::$resolver = null;
        self::$store = null;
        self::$resolved = false;
        self::$maps = [];
    }

    public static function store(): ?CacheStoreContract
    {
        if (self::$resolver === null || self::$resolving) {
            return null;
        }

        if (!self::$resolved) {
            self::$resolving = true;

            try {
                self::$store = (self::$resolver)();
            } catch (Throwable) {
                self::$store = null;
            } finally {
                self::$resolving = false;
                self::$resolved = true;
            }
        }

        return self::$store;
    }

    public static function active(): bool
    {
        return self::store() !== null;
    }

    /**
     * Словарь, который грузится из ОЗУ одним запросом и дописывается пачкой.
     */
    public static function map(string $name): ?RamMap
    {
        $store = self::store();

        if ($store === null) {
            return null;
        }

        return self::$maps[$name] ??= new RamMap($store, 'ram.map.' . $name);
    }

    /** Записать накопленное во всех словарях (конец запроса, остановка воркера). */
    public static function flush(): void
    {
        foreach (self::$maps as $map) {
            $map->flush();
        }
    }
}
