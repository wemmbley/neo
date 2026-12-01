<?php

declare(strict_types=1);

namespace Neo\Information\Cache\Stores;

use Neo\Information\Cache\Contracts\PrefixFlushableContract;
use Neo\Information\Cache\Contracts\PrunableContract;
use Neo\Information\Cache\Contracts\RamStoreContract;
use Neo\Information\Memory\Codec;
use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\MemoryManager;

/**
 * Cache в оперативной памяти через демона Memory (`php cli serve:memory`).
 * Срок жизни хранит и соблюдает демон, поэтому fetch() возвращает expires = null.
 *
 * Если демон недоступен и fail_silently=true (по умолчанию), сайт не падает: чтение — промах,
 * запись — false. Так лежащий кэш замедляет сайт, но не роняет его.
 *
 * Ключи получают префикс «prefix:». Flush удаляет только ключи этого префикса
 * (пустой префикс = всё содержимое демона).
 */
class MemoryStore extends BasicStore implements PrunableContract, RamStoreContract, PrefixFlushableContract
{
    public function __construct(
        private readonly MemoryManager $memory,
        string $prefix = '',
        private readonly bool $failSilently = true,
    ) {
        parent::__construct($prefix);
    }

    public function memory(): MemoryManager
    {
        return $this->memory;
    }

    protected function prefixed(string $key): string
    {
        return $this->prefix === '' ? $key : $this->prefix . ':' . $key;
    }

    protected function fetch(string $key): ?array
    {
        return $this->guard(function () use ($key): ?array {
            $raw = $this->memory->getRaw($this->prefixed($key));

            return $raw === null ? null : ['value' => Codec::decode($raw), 'expires' => null];
        }, null);
    }

    protected function write(string $key, mixed $value, ?int $expiresAt): bool
    {
        return $this->guard(fn (): bool => $this->memory->putAt($this->prefixed($key), $value, $expiresAt ?? 0), false);
    }

    protected function writeIfAbsent(string $key, mixed $value, ?int $expiresAt): bool
    {
        return $this->guard(fn (): bool => $this->memory->addAt($this->prefixed($key), $value, $expiresAt ?? 0), false);
    }

    protected function remove(string $key): bool
    {
        return $this->guard(function () use ($key): bool {
            $this->memory->delete($this->prefixed($key));

            return true;
        }, false);
    }

    public function flush(): bool
    {
        return $this->guard(function (): bool {
            $this->memory->flushPrefix($this->prefix === '' ? '' : $this->prefix . ':');

            return true;
        }, false);
    }

    public function flushPrefix(string $prefix): int
    {
        return $this->guard(fn (): int => $this->memory->flushPrefix($this->prefixed($prefix)), 0);
    }

    public function many(array $keys): array
    {
        $keys = array_values(array_map('strval', $keys));

        if ($keys === []) {
            return [];
        }

        $found = $this->guard(function () use ($keys): array {
            $values = $this->memory->many(array_map($this->prefixed(...), $keys));

            return $values;
        }, []);

        $result = [];

        foreach ($keys as $key) {
            $this->assertKey($key);
            $result[$key] = $found[$this->prefixed($key)] ?? null;
        }

        return $result;
    }

    /** Атомарно на стороне демона (BasicStore читал бы и писал двумя запросами). */
    public function increment(string $key, int|float $value = 1): int|float|false
    {
        $this->assertKey($key);

        return $this->guard(fn (): int|float|false => $this->memory->increment($this->prefixed($key), $value), false);
    }

    public function prune(): int
    {
        return $this->guard(fn (): int => $this->memory->prune(), 0);
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @param T $fallback
     * @return T
     */
    private function guard(callable $operation, mixed $fallback): mixed
    {
        try {
            return $operation();
        } catch (MemoryConnectionException $e) {
            if (!$this->failSilently) {
                throw $e;
            }

            return $fallback;
        }
    }
}
