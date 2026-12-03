<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Store;

use Closure;

/** В памяти одного процесса: тесты, один воркер, разработка. Размер ограничен, старое вытесняется. */
final class MemoryStore implements Store
{
    /** @var array<string, array{0: int, 1: list<int>}> */
    private array $rows = [];

    public function __construct(
        private readonly int $limit = 200_000,
        private readonly ?Closure $clock = null,
    ) {}

    public function update(string $key, Closure $fn, int $ttl): array
    {
        $value = $fn($this->get($key));

        if (!isset($this->rows[$key]) && count($this->rows) >= $this->limit) {
            $this->evict();
        }

        $this->rows[$key] = [$this->now() + $ttl, $value];

        return $value;
    }

    public function get(string $key): array
    {
        $row = $this->rows[$key] ?? null;

        if ($row === null) {
            return [];
        }

        if ($row[0] <= $this->now()) {
            unset($this->rows[$key]);

            return [];
        }

        return $row[1];
    }

    public function forget(string $key): void
    {
        unset($this->rows[$key]);
    }

    public function count(): int
    {
        return count($this->rows);
    }

    private function evict(): void
    {
        $now = $this->now();

        foreach ($this->rows as $key => [$expires]) {
            if ($expires <= $now) {
                unset($this->rows[$key]);
            }
        }

        if (count($this->rows) >= $this->limit) {
            # Всё живое: выбрасываем старейшую половину (по порядку вставки).
            $this->rows = array_slice($this->rows, intdiv(count($this->rows), 2), null, true);
        }
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }
}
