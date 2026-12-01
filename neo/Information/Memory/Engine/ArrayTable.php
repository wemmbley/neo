<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Engine;

use Closure;
use Generator;
use Neo\Information\Memory\Exceptions\MemoryFullException;

/**
 * Таблица в массиве PHP: работает везде (в том числе в Windows, где нет System V shm).
 * Данные живут в куче процесса демона и пропадают вместе с ним (восстановление: sqlite-снимок).
 */
final class ArrayTable implements TableContract
{
    /** @var array<string, array{0: string, 1: int}> */
    private array $items = [];

    private int $bytes = 0;

    /** @var Closure(): int */
    private Closure $clock;

    public function __construct(private readonly int $limit = 128 * 1024 * 1024, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function name(): string
    {
        return 'array';
    }

    public function get(string $key): ?array
    {
        $item = $this->items[$key] ?? null;

        if ($item === null) {
            return null;
        }

        if ($item[1] !== 0 && $item[1] <= ($this->clock)()) {
            $this->delete($key);

            return null;
        }

        return $item;
    }

    public function set(string $key, string $value, int $expires = 0): void
    {
        $old = $this->items[$key] ?? null;
        $delta = strlen($key) + strlen($value) - ($old === null ? 0 : strlen($key) + strlen($old[0]));

        if ($this->bytes + $delta > $this->limit) {
            throw new MemoryFullException("Memory (array): лимит {$this->limit} байт исчерпан.");
        }

        $this->items[$key] = [$value, $expires];
        $this->bytes += $delta;
    }

    public function add(string $key, string $value, int $expires = 0): bool
    {
        if ($this->get($key) !== null) {
            return false;
        }

        $this->set($key, $value, $expires);

        return true;
    }

    public function delete(string $key): bool
    {
        $item = $this->items[$key] ?? null;

        if ($item === null) {
            return false;
        }

        $this->bytes -= strlen($key) + strlen($item[0]);
        unset($this->items[$key]);

        return true;
    }

    public function setExpiry(string $key, int $expires): bool
    {
        $item = $this->get($key);

        if ($item === null) {
            return false;
        }

        $this->items[$key][1] = $expires;

        return true;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function keys(string $prefix = '', int $limit = 0): array
    {
        $now = ($this->clock)();
        $keys = [];

        foreach ($this->items as $key => $item) {
            if (($item[1] !== 0 && $item[1] <= $now) || ($prefix !== '' && !str_starts_with((string) $key, $prefix))) {
                continue;
            }

            $keys[] = (string) $key;

            if ($limit > 0 && count($keys) >= $limit) {
                break;
            }
        }

        return $keys;
    }

    public function deletePrefix(string $prefix): int
    {
        $removed = 0;

        foreach (array_keys($this->items) as $key) {
            if (str_starts_with((string) $key, $prefix) && $this->delete((string) $key)) {
                $removed++;
            }
        }

        return $removed;
    }

    public function prune(): int
    {
        $now = ($this->clock)();
        $removed = 0;

        foreach ($this->items as $key => $item) {
            if ($item[1] !== 0 && $item[1] <= $now && $this->delete((string) $key)) {
                $removed++;
            }
        }

        return $removed;
    }

    public function flush(): void
    {
        $this->items = [];
        $this->bytes = 0;
    }

    public function entries(): Generator
    {
        $now = ($this->clock)();

        foreach ($this->items as $key => $item) {
            if ($item[1] === 0 || $item[1] > $now) {
                yield (string) $key => $item;
            }
        }
    }

    public function stats(): array
    {
        return [
            'engine' => 'array',
            'entries' => count($this->items),
            'capacity' => $this->limit,
            'live_bytes' => $this->bytes,
            'garbage_bytes' => 0,
            'php_memory' => memory_get_usage(true),
        ];
    }

    public function close(): void {}
}
