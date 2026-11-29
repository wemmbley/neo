<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Agent;

/**
 * Накопитель одного запроса: сюда слушатель SQL, пул соединений и (при желании) код приложения складывают
 * время фаз. Лежит в Context запроса, поэтому в Swoole запросы одного воркера не смешиваются.
 */
final class RequestStat
{
    public int $emitNs = 0;

    public int $dbUs = 0;

    public int $dbCount = 0;

    public int $poolUs = 0;

    public int $viewUs = 0;

    public int $httpUs = 0;

    /** @var array{ru_utime.tv_sec: int, ru_utime.tv_usec: int, ru_stime.tv_sec: int, ru_stime.tv_usec: int}|null */
    public ?array $cpu0 = null;

    /** @var array<int, array{0: int, 1: int, 2: int, 3: string}> хеш шаблона SQL => [число, сумма мкс, максимум мкс, SQL] */
    public array $queries = [];

    public function __construct(public readonly int $startNs) {}

    /** Запрос к БД. $sql это шаблон с плейсхолдерами (значения идут отдельно), поэтому нормализация не нужна. */
    public function query(string $sql, float $ms): void
    {
        $us = (int) ($ms * 1000);
        $this->dbUs += $us;
        $this->dbCount++;
        $hash = crc32($sql);

        if (isset($this->queries[$hash])) {
            $q = &$this->queries[$hash];
            $q[0]++;
            $q[1] += $us;

            if ($us > $q[2]) {
                $q[2] = $us;
            }

            return;
        }

        if (count($this->queries) < 16) {
            $this->queries[$hash] = [1, $us, $us, $sql];
        }
    }

    /** Ожидание свободного соединения из пула, секунды. */
    public function poolWait(float $seconds): void
    {
        $this->poolUs += (int) ($seconds * 1_000_000);
    }

    /** Произвольная фаза из кода приложения: `RequestObserver::phase('view', $ms)`. */
    public function phase(string $name, float $ms): void
    {
        $us = (int) ($ms * 1000);

        match ($name) {
            'view' => $this->viewUs += $us,
            'http' => $this->httpUs += $us,
            default => null,
        };
    }
}
