<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\System;

/**
 * Источник системных метрик для демона мониторинга: нагрузка ядер, память, процессы.
 *
 * Реализации зависят от ОС и живут только в процессе демона (`php cli serve:monitor`): воркеры приложения
 * системных метрик не читают, поэтому ни Linux-, ни Windows-код не добавляет нагрузки приложению.
 */
interface SystemProbe
{
    public function name(): string;

    /**
     * Один замер (демон вызывает раз в секунду). Значения, которых ОС не даёт, равны null/пусты.
     *
     * @param list<int> $pids процессы приложения, которые надо показать подробно (воркеры и их родители)
     * @return array{
     *     cpu: float|null,
     *     cores: list<float>,
     *     mem: array{total: int, used: int, available: int, swap_total: int, swap_used: int}|null,
     *     load: list<float>|null,
     *     procs: array<int, array{ppid: int|null, name: string, cmd: string, cpu: float, rss: int, threads: int}>,
     *     top: list<array{pid: int, name: string, cpu: float, rss: int}>
     * }
     */
    public function sample(array $pids): array;

    /** Освобождает ресурсы (вспомогательные процессы). */
    public function close(): void;
}
