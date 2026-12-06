<?php

declare(strict_types=1);

namespace Neo\Information\Cache\Managers;

use Closure;
use DateInterval;
use DateTimeInterface;
use Neo\Diagnostic\DebugBar\DebugBar;
use Neo\Information\Cache\Contracts\CacheStoreContract;
use Neo\Information\Cache\Contracts\RamStoreContract;
use Neo\Information\Cache\Exceptions\CacheNotConfiguredException;
use Neo\Information\Cache\Stores\ArrayStore;
use Neo\Information\Cache\Stores\FileStore;
use Neo\Information\Cache\Transfers\CacheTransfer;
use Neo\Information\Persistence\Storage\Contracts\StorageManagerContract;
use Throwable;

/**
 * Создаёт и кеширует хранилища. Сам реализует CacheStoreContract и
 * проксирует вызовы в хранилище по умолчанию, поэтому Cache::get() работает напрямую,
 * а Cache::store('file')->get() выбирает конкретный стор.
 *
 * Конфиг (CacheTransfer):
 * new CacheTransfer([
 *   'default' => 'file',
 *   'prefix'  => 'neo',
 *   'stores'  => [
 *     'array' => ['driver' => 'array', 'serialize' => true],
 *     'file'  => ['driver' => 'file', 'disk' => 'local', 'directory' => 'cache'],
 *   ],
 * ])
 *
 * Конфиг отдельного стора остаётся массивом: набор ключей зависит от драйвера.
 * Ключ prefix стора (если задан) перекрывает общий префикс.
 */
class CacheManager implements CacheStoreContract
{
    /** @var array<string, CacheStoreContract> */
    private array $stores = [];

    /** @var array<string, Closure(array): CacheStoreContract> */
    private array $extensions = [];

    public function __construct(
        private readonly CacheTransfer $config,
        private readonly ?StorageManagerContract $storage = null,
    ) {}

    // ── Управление хранилищами ─────────────────────────────

    public function getDefaultStore(): string
    {
        return $this->config->default;
    }

    /**
     * Включён ли кэш Neo (CACHE_ENABLED).
     */
    public function enabled(): bool
    {
        return $this->config->enabled;
    }

    /**
     * Стор по умолчанию, если кэш включён и стор лежит в ОЗУ (memory, redis). Иначе null.
     * Именно его используют View, Route и Kernel для своего внутреннего кэша.
     */
    public function ramStore(): ?CacheStoreContract
    {
        if (!$this->config->enabled) {
            return null;
        }

        try {
            $store = $this->store();
        } catch (Throwable) {
            return null;
        }

        return $store instanceof RamStoreContract ? $store : null;
    }

    /**
     * Секция конфига Cache (memory, redis) для драйверов, которые подключаются снаружи.
     *
     * @return array<string, mixed>
     */
    public function section(string $name): array
    {
        return match ($name) {
            'memory' => $this->config->memory,
            'redis' => $this->config->redis,
            default => [],
        };
    }

    public function store(?string $name = null): CacheStoreContract
    {
        $name ??= $this->getDefaultStore();

        return $this->stores[$name] ??= $this->resolve($name);
    }

    /**
     * Создать стор на лету, не регистрируя его.
     */
    public function build(array $config): CacheStoreContract
    {
        return $this->make($config);
    }

    /**
     * Добавить драйвер. Фабрика получает конфиг стора и возвращает CacheStoreContract.
     */
    public function extend(string $driver, Closure $factory): static
    {
        $this->extensions[$driver] = $factory;

        return $this;
    }

    /**
     * Подменить стор in-memory копией (для тестов).
     */
    public function fake(?string $name = null): CacheStoreContract
    {
        $name ??= $this->getDefaultStore();

        return $this->stores[$name] = new ArrayStore($this->config->prefix);
    }

    /**
     * Сбросить закешированный экземпляр стора (пересоздастся при следующем обращении).
     */
    public function purge(?string $name = null): void
    {
        unset($this->stores[$name ?? $this->getDefaultStore()]);
    }

    private function resolve(string $name): CacheStoreContract
    {
        $config = $this->config->stores[$name] ?? null;

        if (!is_array($config)) {
            throw new CacheNotConfiguredException("Cache store [{$name}] is not configured.");
        }

        return $this->make($config, $name);
    }

    private function make(array $config, string $name = '(inline)'): CacheStoreContract
    {
        $driver = $config['driver'] ?? null;

        if (!is_string($driver) || $driver === '') {
            throw new CacheNotConfiguredException("Cache store [{$name}] has no driver.");
        }

        $config['prefix'] ??= $this->config->prefix;

        if (isset($this->extensions[$driver])) {
            $store = ($this->extensions[$driver])($config);

            if (!$store instanceof CacheStoreContract) {
                throw new CacheNotConfiguredException(
                    "Custom cache driver [{$driver}] must return " . CacheStoreContract::class . '.'
                );
            }

            return $store;
        }

        return match ($driver) {
            'array' => new ArrayStore((string) $config['prefix'], (bool) ($config['serialize'] ?? true)),
            'file' => $this->makeFileStore($config, $name),
            default => throw new CacheNotConfiguredException("Cache driver [{$driver}] is not supported (store [{$name}])."),
        };
    }

    private function makeFileStore(array $config, string $name): FileStore
    {
        if ($this->storage === null) {
            throw new CacheNotConfiguredException(
                "Cache store [{$name}] uses the file driver, but no StorageManager was passed to CacheManager."
            );
        }

        $disk = $this->storage->disk(isset($config['disk']) ? (string) $config['disk'] : null);

        return new FileStore($disk, (string) ($config['directory'] ?? 'cache'), (string) $config['prefix']);
    }

    // ── Проксирование в стор по умолчанию ──────────────────

    /**
     * Дебагбар считает обращения через фасад Cache и менеджер. Пока APP_DEBUGBAR выключен, вызов уходит
     * прямо в стор: ни замера времени, ни лишних объектов.
     *
     * @param string|list<string>|null $key
     */
    private function traced(string $op, string|array|null $key, \Closure $call, ?\Closure $hit = null): mixed
    {
        $start = microtime(true);
        $result = $call();

        DebugBar::cache($op, $key, $hit === null ? null : $hit($result), (microtime(true) - $start) * 1000, $this->getDefaultStore());

        return $result;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (!DebugBar::$on) {
            return $this->store()->get($key, $default);
        }

        # Промах отличаем от значения, равного $default, через уникальный маркер.
        $miss = new \stdClass();
        $value = $this->traced('get', $key, fn (): mixed => $this->store()->get($key, $miss), static fn (mixed $v): bool => $v !== $miss);

        return $value === $miss ? ($default instanceof Closure ? $default() : $default) : $value;
    }

    public function many(array $keys): array
    {
        return DebugBar::$on
            ? $this->traced('many', array_map('strval', array_values($keys)), fn (): array => $this->store()->many($keys), static fn (array $v): bool => count(array_filter($v, static fn (mixed $x): bool => $x !== null)) > 0)
            : $this->store()->many($keys);
    }

    public function has(string|array $key): bool
    {
        return DebugBar::$on
            ? $this->traced('has', $key, fn (): bool => $this->store()->has($key), static fn (bool $v): bool => $v)
            : $this->store()->has($key);
    }

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return DebugBar::$on
            ? $this->traced('put', $key, fn (): bool => $this->store()->put($key, $value, $ttl))
            : $this->store()->put($key, $value, $ttl);
    }

    public function putMany(array $values, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return DebugBar::$on
            ? $this->traced('putMany', array_map('strval', array_keys($values)), fn (): bool => $this->store()->putMany($values, $ttl))
            : $this->store()->putMany($values, $ttl);
    }

    public function forget(string|array $key): bool
    {
        return DebugBar::$on
            ? $this->traced('forget', $key, fn (): bool => $this->store()->forget($key))
            : $this->store()->forget($key);
    }

    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        if (!DebugBar::$on) {
            return $this->store()->remember($key, $ttl, $callback);
        }

        $computed = false;

        return $this->traced('remember', $key, fn (): mixed => $this->store()->remember($key, $ttl, function () use ($callback, &$computed): mixed {
            $computed = true;

            return $callback();
        }), static function () use (&$computed): bool {
            return !$computed;
        });
    }

    public function rememberForever(string $key, Closure $callback): mixed
    {
        if (!DebugBar::$on) {
            return $this->store()->rememberForever($key, $callback);
        }

        $computed = false;

        return $this->traced('rememberForever', $key, fn (): mixed => $this->store()->rememberForever($key, function () use ($callback, &$computed): mixed {
            $computed = true;

            return $callback();
        }), static function () use (&$computed): bool {
            return !$computed;
        });
    }

    public function forever(string $key, mixed $value): bool
    {
        return DebugBar::$on
            ? $this->traced('forever', $key, fn (): bool => $this->store()->forever($key, $value))
            : $this->store()->forever($key, $value);
    }

    public function flush(): bool
    {
        return DebugBar::$on
            ? $this->traced('flush', null, fn (): bool => $this->store()->flush())
            : $this->store()->flush();
    }

    public function add(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return DebugBar::$on
            ? $this->traced('add', $key, fn (): bool => $this->store()->add($key, $value, $ttl))
            : $this->store()->add($key, $value, $ttl);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        if (!DebugBar::$on) {
            return $this->store()->pull($key, $default);
        }

        $miss = new \stdClass();
        $value = $this->traced('pull', $key, fn (): mixed => $this->store()->pull($key, $miss), static fn (mixed $v): bool => $v !== $miss);

        return $value === $miss ? ($default instanceof Closure ? $default() : $default) : $value;
    }

    public function increment(string $key, int|float $value = 1): int|float|false
    {
        return DebugBar::$on
            ? $this->traced('increment', $key, fn (): int|float|false => $this->store()->increment($key, $value))
            : $this->store()->increment($key, $value);
    }

    public function decrement(string $key, int|float $value = 1): int|float|false
    {
        return DebugBar::$on
            ? $this->traced('decrement', $key, fn (): int|float|false => $this->store()->decrement($key, $value))
            : $this->store()->decrement($key, $value);
    }
}
