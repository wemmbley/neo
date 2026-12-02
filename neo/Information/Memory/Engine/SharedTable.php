<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Engine;

use Closure;
use FFI;
use FFI\CData;
use Generator;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Exceptions\MemoryFullException;
use Neo\Information\Memory\MemoryBootstrap;

/**
 * Хеш-таблица в сегменте System V shared memory (через FFI, см. {@see MemoryBootstrap}).
 *
 * Зачем она, если есть {@see ArrayTable}:
 *  - данные лежат вне кучи PHP: громоздкие результаты JOIN не упираются в memory_limit демона;
 *  - сегмент переживает перезапуск и падение демона: новый демон подключается к тому же сегменту
 *    и сразу отдаёт все данные (sqlite-снимок нужен только после перезагрузки сервера);
 *  - объём ограничен размером сегмента: переполнение даёт MemoryFullException, а не OOM процесса.
 *
 * Писатель один (демон, его цикл событий), блокировки не нужны. Сбой посреди записи ловит флаг dirty
 * в заголовке: при следующем подключении сегмент считается повреждённым и пересоздаётся.
 *
 * Раскладка сегмента:
 *
 *   [0 .. 72)            NeoMemHeader
 *   [128 .. 128+8*B)     B бакетов uint64: смещение первой записи цепочки (0 — пусто)
 *   [heapStart .. top)   записи подряд (bump-аллокатор), выровнены по 8 байт
 *
 *   запись = NeoMemEntry (40 байт) + ключ + значение; cap — полный размер записи с выравниванием.
 *
 * Удалённая запись остаётся в куче мёртвой (state = 0) до уплотнения. Уплотнение (compact) сдвигает живые
 * записи вниз и перестраивает бакеты; оно запускается, только когда не хватило места.
 */
final class SharedTable implements TableContract
{
    private const int MAGIC = 0x4E454F4D454D3031; // "NEOMEM01"

    private const int VERSION = 1;

    private const int ENTRY = 40;

    private const int BUCKETS_AT = 128;

    private FFI $ffi;

    /** uint8_t* — начало сегмента. */
    private CData $base;

    private CData $header;

    /** uint64_t* — массив бакетов. */
    private CData $bucket;

    private int $buckets;

    private int $heapStart;

    private int $size;

    private bool $recovered;

    private bool $reset;

    /** @var Closure(): int */
    private Closure $clock;

    private function __construct(
        private readonly int $key,
        private readonly int $shmId,
        CData $address,
        int $size,
        ?int $buckets,
        ?Closure $clock,
        bool $mayInitialize,
        private readonly bool $sizeMismatch,
    ) {
        $this->ffi = MemoryBootstrap::ffi() ?? throw new MemoryException('FFI недоступен.');
        $this->clock = $clock ?? static fn (): int => time();
        $this->base = $this->ffi->cast('uint8_t*', $address);
        $this->header = $this->ffi->cast('NeoMemHeader*', $this->base);

        $header = $this->header;
        $valid = $header->magic === self::MAGIC
            && $header->version === self::VERSION
            && $header->size >= 4096
            && $header->heapStart > self::BUCKETS_AT
            && $header->heapStart < $header->size
            && $header->top >= $header->heapStart
            && $header->top <= $header->size
            && $header->buckets > 0;

        $this->reset = $valid && $header->dirty !== 0;
        $this->recovered = $valid && $header->dirty === 0;

        if (!$this->recovered) {
            if (!$mayInitialize) {
                throw new MemoryException(
                    'Сегмент shm существует, но размер не совпадает с настройкой, а заголовок не опознан: '
                    . 'перезапустите демон с --reset.'
                );
            }

            $this->initialize($size, $buckets);
        }

        $this->size = $this->header->size;
        $this->buckets = $this->header->buckets;
        $this->heapStart = $this->header->heapStart;
        $this->bucket = $this->ffi->cast('uint64_t*', $this->base + self::BUCKETS_AT);
    }

    /**
     * Подключиться к сегменту с этим ключом или создать его.
     *
     * @throws MemoryException
     */
    public static function open(int $key, int $size, ?int $buckets = null, ?Closure $clock = null): self
    {
        $ffi = MemoryBootstrap::ffi() ?? throw new MemoryException(
            'System V shm недоступна: ' . (MemoryBootstrap::error() ?? 'FFI выключен') . '.'
        );

        $mismatch = false;
        $mayInitialize = true;
        $id = $ffi->shmget($key, $size, MemoryBootstrap::IPC_CREAT | 0o600);

        if ($id < 0) {
            # Сегмент уже есть, но меньше запрошенного: работаем в нём как есть (размер узнаем из заголовка).
            $id = $ffi->shmget($key, 0, 0o600);
            $mismatch = true;
            $mayInitialize = false;
        }

        if ($id < 0) {
            throw new MemoryException("shmget(key={$key}, size={$size}) не удался: нет прав или исчерпан лимит ядра (kernel.shmmax).");
        }

        $address = $ffi->shmat($id, null, 0);

        if ($ffi->cast('intptr_t', $address)->cdata === -1) {
            throw new MemoryException("shmat(id={$id}) не удался.");
        }

        return new self($key, $id, $address, $size, $buckets, $clock, $mayInitialize, $mismatch);
    }

    /** true: сегмент уже содержал целостные данные прошлого запуска. */
    public function recovered(): bool
    {
        return $this->recovered;
    }

    /** true: сегмент был помечен как «запись не завершена» (демон упал посреди операции) и пересоздан. */
    public function wasCorrupted(): bool
    {
        return $this->reset;
    }

    public function name(): string
    {
        return 'shm';
    }

    // ── Операции ───────────────────────────────────────────

    public function get(string $key): ?array
    {
        $off = $this->locate($key, crc32($key));

        if ($off === 0) {
            return null;
        }

        $e = $this->entry($off);
        $expires = $e->expires;

        if ($expires !== 0 && $expires <= ($this->clock)()) {
            $this->begin();
            $this->unlink($off);
            $this->end();

            return null;
        }

        $length = $e->vlen;

        return [
            $length === 0 ? '' : FFI::string($this->base + ($off + self::ENTRY + $e->klen), $length),
            $expires,
        ];
    }

    public function set(string $key, string $value, int $expires = 0): void
    {
        $hash = crc32($key);
        $klen = strlen($key);
        $vlen = strlen($value);
        $need = (self::ENTRY + $klen + $vlen + 7) & ~7;

        $this->begin();

        try {
            $off = $this->locate($key, $hash);

            if ($off !== 0) {
                $e = $this->entry($off);

                if ($e->cap >= $need) {
                    if ($vlen > 0) {
                        FFI::memcpy($this->base + ($off + self::ENTRY + $klen), $value, $vlen);
                    }

                    $e->vlen = $vlen;
                    $e->expires = $expires;

                    return;
                }

                $this->unlink($off);
            }

            $off = $this->allocate($need);
            $e = $this->entry($off);
            $e->expires = $expires;
            $e->hash = $hash;
            $e->klen = $klen;
            $e->vlen = $vlen;
            $e->cap = $need;
            $e->state = 1;

            FFI::memcpy($this->base + ($off + self::ENTRY), $key, $klen);

            if ($vlen > 0) {
                FFI::memcpy($this->base + ($off + self::ENTRY + $klen), $value, $vlen);
            }

            $index = $hash % $this->buckets;
            $e->next = $this->bucket[$index];
            $this->bucket[$index] = $off;

            $this->header->count++;
            $this->header->live += $need;
        } finally {
            $this->end();
        }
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
        $off = $this->locate($key, crc32($key));

        if ($off === 0) {
            return false;
        }

        $this->begin();
        $this->unlink($off);
        $this->end();

        return true;
    }

    public function setExpiry(string $key, int $expires): bool
    {
        if ($this->get($key) === null) {
            return false;
        }

        $this->entry($this->locate($key, crc32($key)))->expires = $expires;

        return true;
    }

    public function count(): int
    {
        return $this->header->count;
    }

    public function keys(string $prefix = '', int $limit = 0): array
    {
        $now = ($this->clock)();
        $keys = [];

        foreach ($this->walk() as $off => $e) {
            if ($e->state !== 1 || ($e->expires !== 0 && $e->expires <= $now)) {
                continue;
            }

            $key = FFI::string($this->base + ($off + self::ENTRY), $e->klen);

            if ($prefix !== '' && !str_starts_with($key, $prefix)) {
                continue;
            }

            $keys[] = $key;

            if ($limit > 0 && count($keys) >= $limit) {
                break;
            }
        }

        return $keys;
    }

    public function deletePrefix(string $prefix): int
    {
        $removed = 0;

        $this->begin();

        try {
            foreach ($this->walk() as $off => $e) {
                if ($e->state !== 1) {
                    continue;
                }

                $key = FFI::string($this->base + ($off + self::ENTRY), $e->klen);

                if (str_starts_with($key, $prefix)) {
                    $this->unlink($off);
                    $removed++;
                }
            }
        } finally {
            $this->end();
        }

        return $removed;
    }

    public function prune(): int
    {
        $now = ($this->clock)();
        $removed = 0;

        $this->begin();

        try {
            foreach ($this->walk() as $off => $e) {
                if ($e->state === 1 && $e->expires !== 0 && $e->expires <= $now) {
                    $this->unlink($off);
                    $removed++;
                }
            }

            $used = $this->header->top - $this->heapStart;

            if ($this->header->garbage > 1_048_576 && $this->header->garbage * 2 > $used) {
                $this->compact();
            }
        } finally {
            $this->end();
        }

        return $removed;
    }

    public function flush(): void
    {
        $this->begin();

        $this->ffi->memset($this->base + self::BUCKETS_AT, 0, $this->buckets * 8);

        $h = $this->header;
        $h->top = $this->heapStart;
        $h->count = 0;
        $h->garbage = 0;
        $h->live = 0;

        $this->end();
    }

    public function entries(): Generator
    {
        $now = ($this->clock)();

        foreach ($this->walk() as $off => $e) {
            if ($e->state !== 1 || ($e->expires !== 0 && $e->expires <= $now)) {
                continue;
            }

            $klen = $e->klen;
            $vlen = $e->vlen;

            yield FFI::string($this->base + ($off + self::ENTRY), $klen) => [
                $vlen === 0 ? '' : FFI::string($this->base + ($off + self::ENTRY + $klen), $vlen),
                $e->expires,
            ];
        }
    }

    public function stats(): array
    {
        $h = $this->header;

        return [
            'engine' => 'shm',
            'entries' => $h->count,
            'capacity' => $this->size - $this->heapStart,
            'used_bytes' => $h->top - $h->heapStart,
            'live_bytes' => $h->live,
            'garbage_bytes' => $h->garbage,
            'buckets' => $this->buckets,
            'segment_size' => $this->size,
            'shm_key' => $this->key,
            'shm_id' => $this->shmId,
            'recovered' => $this->recovered,
            'size_mismatch' => $this->sizeMismatch,
        ];
    }

    /**
     * Отметка «демон жив» для прямых читателей ({@see SharedReader}): они доверяют сегменту, только пока она свежая.
     * 0 — демона нет (штатная остановка).
     */
    public function heartbeat(?int $time = null): void
    {
        $this->header->heartbeat = $time ?? ($this->clock)();
    }

    public function close(): void
    {
        $this->header->heartbeat = 0;
        $this->ffi->shmdt($this->base);
    }

    // ── Внутренности ───────────────────────────────────────

    private function entry(int $offset): CData
    {
        return $this->ffi->cast('NeoMemEntry*', $this->base + $offset);
    }

    private function begin(): void
    {
        $this->header->dirty = 1;
    }

    private function end(): void
    {
        # seq растёт до сброса dirty: читатель, начавший чтение до записи, увидит другой seq и повторит.
        $this->header->seq++;
        $this->header->dirty = 0;
    }

    /**
     * Первая запись цепочки бакета, где совпал ключ (живая). 0 — нет.
     */
    private function locate(string $key, int $hash): int
    {
        $klen = strlen($key);
        $off = $this->bucket[$hash % $this->buckets];

        while ($off !== 0) {
            $e = $this->entry($off);

            if ($e->hash === $hash && $e->klen === $klen && $e->state === 1
                && FFI::memcmp($this->base + ($off + self::ENTRY), $key, $klen) === 0) {
                return $off;
            }

            $off = $e->next;
        }

        return 0;
    }

    /**
     * Исключить запись из цепочки и пометить мёртвой (место вернётся при уплотнении).
     */
    private function unlink(int $off): void
    {
        $e = $this->entry($off);
        $index = $e->hash % $this->buckets;
        $current = $this->bucket[$index];

        if ($current === $off) {
            $this->bucket[$index] = $e->next;
        } else {
            while ($current !== 0) {
                $c = $this->entry($current);

                if ($c->next === $off) {
                    $c->next = $e->next;

                    break;
                }

                $current = $c->next;
            }
        }

        $e->state = 0;
        $this->header->count--;
        $this->header->live -= $e->cap;
        $this->header->garbage += $e->cap;
    }

    private function allocate(int $need): int
    {
        $h = $this->header;

        if ($h->top + $need > $h->size) {
            if ($h->garbage > 0) {
                $this->compact();
            }

            if ($h->top + $need > $h->size) {
                $free = $h->size - $h->top;

                throw new MemoryFullException("Memory (shm): в арене нет места под {$need} байт (свободно {$free}).");
            }
        }

        $off = $h->top;
        $h->top = $off + $need;

        return $off;
    }

    /**
     * Сдвинуть живые записи вниз, выбросив мёртвые, и перестроить бакеты.
     */
    private function compact(): void
    {
        $h = $this->header;
        $read = $this->heapStart;
        $write = $this->heapStart;
        $top = $h->top;

        while ($read < $top) {
            $e = $this->entry($read);
            $cap = $e->cap;

            if ($e->state === 1) {
                if ($write !== $read) {
                    $this->ffi->memmove($this->base + $write, $this->base + $read, $cap);
                }

                $write += $cap;
            }

            $read += $cap;
        }

        $this->ffi->memset($this->base + self::BUCKETS_AT, 0, $this->buckets * 8);

        for ($off = $this->heapStart; $off < $write;) {
            $e = $this->entry($off);
            $index = $e->hash % $this->buckets;
            $e->next = $this->bucket[$index];
            $this->bucket[$index] = $off;
            $off += $e->cap;
        }

        $h->top = $write;
        $h->garbage = 0;
    }

    /**
     * Все записи кучи подряд (и живые, и мёртвые): смещение => заголовок.
     *
     * @return Generator<int, CData>
     */
    private function walk(): Generator
    {
        $off = $this->heapStart;

        while ($off < $this->header->top) {
            $e = $this->entry($off);
            $cap = $e->cap;

            yield $off => $e;

            if ($cap < self::ENTRY) {
                throw new MemoryException("Memory (shm): повреждена запись по смещению {$off}.");
            }

            $off += $cap;
        }
    }

    private function initialize(int $size, ?int $requestedBuckets): void
    {
        $buckets = $requestedBuckets ?? max(1024, intdiv($size, 512));
        $buckets = 1 << (int) ceil(log($buckets, 2));

        while ($buckets > 64 && self::BUCKETS_AT + $buckets * 8 > intdiv($size, 4)) {
            $buckets >>= 1;
        }

        $heapStart = (self::BUCKETS_AT + $buckets * 8 + 7) & ~7;

        $this->ffi->memset($this->base, 0, $heapStart);

        $h = $this->header;
        $h->version = self::VERSION;
        $h->buckets = $buckets;
        $h->size = $size;
        $h->heapStart = $heapStart;
        $h->top = $heapStart;
        $h->count = 0;
        $h->garbage = 0;
        $h->live = 0;
        $h->dirty = 0;
        $h->magic = self::MAGIC;
    }
}
