<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Ram;

use Neo\Information\Cache\Contracts\CacheStoreContract;
use Throwable;

/**
 * Словарь «ключ → значение» в ОЗУ-кэше под одним ключом.
 *
 * Зачем целиком: сотни мелких записей (план сборки класса, регулярка маршрута) по одному запросу к демону
 * обошлись бы дороже, чем их пересчёт. Поэтому словарь грузится одним GET при первом обращении, а новое пишется
 * пачкой: сразу при первой записи и не чаще раза в секунду, остальное при завершении процесса.
 * Перед записью словарь сливается с актуальным (параллельные процессы не затирают друг друга).
 */
final class RamMap
{
    private const int LIMIT = 5000;

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    /** @var array<string, mixed> */
    private array $pending = [];

    private float $lastFlush = 0.0;

    private static bool $shutdownRegistered = false;

    public function __construct(
        private readonly CacheStoreContract $store,
        private readonly string $key,
    ) {}

    public function get(string $name): mixed
    {
        return $this->load()[$name] ?? null;
    }

    public function set(string $name, mixed $value): void
    {
        $data = $this->load();

        if (count($data) >= self::LIMIT && !array_key_exists($name, $data)) {
            return;
        }

        $this->data[$name] = $value;
        $this->pending[$name] = $value;

        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static fn () => Ram::flush());
        }

        if (microtime(true) - $this->lastFlush > 1.0) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }

        $this->lastFlush = microtime(true);

        try {
            $current = $this->store->get($this->key);
            $merged = is_array($current) ? array_replace($current, $this->pending) : $this->pending;

            if ($this->store->put($this->key, $merged)) {
                $this->data = $merged;
                $this->pending = [];
            }
        } catch (Throwable) {
            # кэш — оптимизация: сбой записи не должен ронять запрос
        }
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        try {
            $value = $this->store->get($this->key);
        } catch (Throwable) {
            $value = null;
        }

        return $this->data = is_array($value) ? $value : [];
    }
}
