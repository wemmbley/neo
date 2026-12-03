<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Store;

use Closure;
use RuntimeException;

/**
 * Файлы с flock: работает везде (FPM, сокетный сервер с воркерами), расширения не нужны.
 *
 * Записи раскладываются по 64 файлам-шардам (по хэшу ключа), каждый читается и пишется целиком под
 * блокировкой: операция атомарна между процессами. Просроченное вычищается при записи, а размер
 * шарда ограничен, поэтому поток запросов с миллионов адресов не заполнит диск.
 */
final class FileStore implements Store
{
    private const int SHARDS = 64;

    public function __construct(
        private readonly string $dir,
        private readonly int $shardLimit = 4000,
        private readonly ?Closure $clock = null,
    ) {}

    public function update(string $key, Closure $fn, int $ttl): array
    {
        $result = [];

        $this->locked($key, function (array $rows) use ($key, $fn, $ttl, &$result): array {
            $now = $this->now();
            $current = isset($rows[$key]) && $rows[$key][0] > $now ? $rows[$key][1] : [];
            $result = $fn($current);

            if (!isset($rows[$key]) && count($rows) >= $this->shardLimit) {
                $rows = $this->shrink($rows, $now);
            }

            $rows[$key] = [$now + $ttl, $result];

            return $rows;
        });

        return $result;
    }

    public function get(string $key): array
    {
        $value = [];

        $this->locked($key, function (array $rows) use ($key, &$value): ?array {
            if (isset($rows[$key]) && $rows[$key][0] > $this->now()) {
                $value = $rows[$key][1];
            }

            return null; # без записи
        });

        return $value;
    }

    public function forget(string $key): void
    {
        $this->locked($key, static function (array $rows) use ($key): array {
            unset($rows[$key]);

            return $rows;
        });
    }

    /**
     * @param Closure(array<string, array{0: int, 1: list<int>}>): ?array<string, array{0: int, 1: list<int>}> $fn null = не писать
     */
    private function locked(string $key, Closure $fn): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new RuntimeException("DDoS: не удалось создать каталог {$this->dir}.");
        }

        $path = $this->dir . '/state-' . str_pad((string) (crc32($key) % self::SHARDS), 2, '0', STR_PAD_LEFT) . '.json';
        $handle = @fopen($path, 'c+');

        if ($handle === false) {
            throw new RuntimeException("DDoS: не удалось открыть {$path}.");
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException("DDoS: не удалось заблокировать {$path}.");
            }

            $raw = stream_get_contents($handle);
            $rows = $raw !== false && $raw !== '' ? json_decode($raw, true) : [];
            $rows = is_array($rows) ? $rows : [];

            $new = $fn($rows);

            if ($new !== null) {
                rewind($handle);
                ftruncate($handle, 0);
                fwrite($handle, json_encode($new, JSON_UNESCAPED_SLASHES));
                fflush($handle);
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param array<string, array{0: int, 1: list<int>}> $rows
     * @return array<string, array{0: int, 1: list<int>}>
     */
    private function shrink(array $rows, int $now): array
    {
        $rows = array_filter($rows, static fn (array $row): bool => $row[0] > $now);

        if (count($rows) >= $this->shardLimit) {
            uasort($rows, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $rows = array_slice($rows, intdiv(count($rows), 2), null, true);
        }

        return $rows;
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }
}
