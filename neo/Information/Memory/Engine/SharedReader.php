<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Engine;

use FFI;
use FFI\CData;
use Neo\Information\Memory\MemoryBootstrap;
use Throwable;

/**
 * Читатель сегмента shm БЕЗ демона и без блокировок: процесс PHP сам ищет ключ в общей памяти.
 * Цена чтения: хеш + пара обращений к памяти (доли микросекунды) против ~45 мкс на круг по сокету.
 *
 * Писатель по-прежнему один (демон). Согласованность — seqlock:
 *  - перед чтением берём seq и проверяем dirty == 0;
 *  - после чтения убеждаемся, что seq не изменился и dirty == 0, иначе результат отбрасывается;
 *  - читатель никогда не доверяет смещениям: каждое проверяется границами сегмента до чтения.
 * Чтение из частично записанной записи возможно только до проверки, поэтому наружу оно не попадает.
 *
 * Читатель доверяет сегменту, пока демон «жив»: он каждую секунду обновляет heartbeat. Если отметка
 * протухла (демон не запущен или остановлен), читатель сдаётся и возвращает управление клиенту — тот сходит
 * в сокет и получит честную ошибку подключения, как и без прямого чтения.
 *
 * Подключение только на чтение (SHM_RDONLY): случайная запись из читателя невозможна.
 */
final class SharedReader
{
    private const int MAGIC = 0x4E454F4D454D3031;

    private const int ENTRY = 40;

    private const int BUCKETS_AT = 128;

    /** Через сколько секунд без heartbeat демон считается остановленным. */
    private const int STALE = 3;

    /** Сколько раз повторить чтение, поймав запись писателя, прежде чем уступить сокету. */
    private const int RETRIES = 4;

    /** @var array<int, self|null> */
    private static array $instances = [];

    private FFI $ffi;

    private ?CData $base = null;

    private ?CData $header = null;

    private ?CData $bucket = null;

    private int $shmId = -1;

    private int $size = 0;

    private int $buckets = 0;

    private int $heapStart = 0;

    private int $checkedAt = 0;

    private int $lastTry = 0;

    private function __construct(private readonly int $key)
    {
        $this->ffi = MemoryBootstrap::ffi() ?? throw new \RuntimeException('ffi');
    }

    /** Читатель этого сегмента (один на процесс) или null, если shm в этом процессе недоступна. */
    public static function for(int $key): ?self
    {
        if (array_key_exists($key, self::$instances)) {
            return self::$instances[$key];
        }

        try {
            return self::$instances[$key] = MemoryBootstrap::available() ? new self($key) : null;
        } catch (Throwable) {
            return self::$instances[$key] = null;
        }
    }

    public static function reset(): void
    {
        foreach (self::$instances as $reader) {
            $reader?->detach();
        }

        self::$instances = [];
    }

    /**
     * @return array{0: string, 1: int}|null|false [закодированное значение, expires] | null: ключа нет |
     *         false: прямое чтение невозможно/сомнительно, спросите демона
     */
    public function get(string $key): array|null|false
    {
        $now = time();

        if (!$this->ready($now)) {
            return false;
        }

        $hash = crc32($key);
        $klen = strlen($key);
        $base = $this->base;
        $header = $this->header;
        $size = $this->size;

        for ($try = 0; $try < self::RETRIES; $try++) {
            if ($header->dirty !== 0) {
                continue;
            }

            $seq = $header->seq;
            $off = $this->bucket[$hash & ($this->buckets - 1)];
            $found = null;
            $hops = 0;
            $torn = false;

            while ($off !== 0) {
                if ($off < $this->heapStart || $off + self::ENTRY > $size || ($off & 7) !== 0 || ++$hops > 1_000_000) {
                    $torn = true;

                    break;
                }

                $e = $this->ffi->cast('NeoMemEntry*', $base + $off);

                if ($e->hash === $hash && $e->klen === $klen && $e->state === 1) {
                    $vlen = $e->vlen;

                    if ($off + self::ENTRY + $klen + $vlen > $size) {
                        $torn = true;

                        break;
                    }

                    if (FFI::memcmp($base + ($off + self::ENTRY), $key, $klen) === 0) {
                        $found = [
                            $vlen === 0 ? '' : FFI::string($base + ($off + self::ENTRY + $klen), $vlen),
                            $e->expires,
                        ];

                        break;
                    }
                }

                $off = $e->next;
            }

            if ($torn || $header->dirty !== 0 || $header->seq !== $seq) {
                continue;
            }

            if ($found !== null && $found[1] !== 0 && $found[1] <= $now) {
                return null;
            }

            return $found;
        }

        return false;
    }

    /** Подключён ли сегмент и жив ли демон. */
    private function ready(int $now): bool
    {
        if ($this->header !== null && $now - $this->checkedAt < 1) {
            return true;
        }

        if ($this->header === null) {
            # Не долбим shmget на каждое чтение, пока демона нет.
            if ($now === $this->lastTry) {
                return false;
            }

            $this->lastTry = $now;

            if (!$this->attach()) {
                return false;
            }
        }

        if ($now - $this->header->heartbeat > self::STALE) {
            # Демон мог быть пересоздан с --reset (новый сегмент под тем же ключом): переподключаемся.
            $id = $this->ffi->shmget($this->key, 0, 0o400);

            if ($id >= 0 && $id !== $this->shmId) {
                $this->detach();

                return $this->attach() && $now - $this->header->heartbeat <= self::STALE;
            }

            return false;
        }

        $this->checkedAt = $now;

        return true;
    }

    private function attach(): bool
    {
        $id = $this->ffi->shmget($this->key, 0, 0o400);

        if ($id < 0) {
            return false;
        }

        $address = $this->ffi->shmat($id, null, MemoryBootstrap::SHM_RDONLY);

        if ($this->ffi->cast('intptr_t', $address)->cdata === -1) {
            return false;
        }

        $base = $this->ffi->cast('uint8_t*', $address);
        $header = $this->ffi->cast('NeoMemHeader*', $base);

        $valid = $header->magic === self::MAGIC
            && $header->version === 1
            && $header->size >= 4096
            && $header->buckets > 0
            && ($header->buckets & ($header->buckets - 1)) === 0
            && $header->heapStart > self::BUCKETS_AT
            && $header->heapStart < $header->size;

        if (!$valid) {
            $this->ffi->shmdt($base);

            return false;
        }

        $this->shmId = $id;
        $this->base = $base;
        $this->header = $header;
        $this->size = $header->size;
        $this->buckets = $header->buckets;
        $this->heapStart = $header->heapStart;
        $this->bucket = $this->ffi->cast('uint64_t*', $base + self::BUCKETS_AT);
        $this->checkedAt = 0;

        return true;
    }

    private function detach(): void
    {
        if ($this->base !== null) {
            $this->ffi->shmdt($this->base);
        }

        $this->base = $this->header = $this->bucket = null;
        $this->shmId = -1;
    }

    public function __destruct()
    {
        $this->detach();
    }
}
