<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

use Neo\Security\Ddos\Store\Store;

/**
 * Детектор по стоимости: фиксированное окно на IP. В записи: начало окна, запросы, суммарная стоимость,
 * обращения к тяжёлым эндпоинтам, время последнего обращения. Превышение любого порога = подозрительный.
 */
final class CostDetector implements Detector
{
    public function __construct(private readonly Store $store) {}

    public function inspect(string $ip, int $cost, bool $heavy, int $now, Settings $settings): Verdict
    {
        $row = $this->store->update('w:' . $ip, static function (array $r) use ($cost, $heavy, $now, $settings): array {
            if ($r === [] || $now - (int) $r[0] >= $settings->window) {
                return [$now, 1, $cost, $heavy ? 1 : 0, $now];
            }

            return [(int) $r[0], $r[1] + 1, $r[2] + $cost, $r[3] + ($heavy ? 1 : 0), $now];
        }, $settings->window * 2);

        return $this->verdict($row, $settings);
    }

    public function settle(string $ip, int $extraCost, int $now, Settings $settings): Verdict
    {
        if ($extraCost <= 0) {
            return Verdict::clean();
        }

        $row = $this->store->update('w:' . $ip, static fn (array $r): array => $r === [] ? [$now, 0, $extraCost, 0, $now] : [$r[0], $r[1], $r[2] + $extraCost, $r[3], $now], $settings->window * 2);

        return $this->verdict($row, $settings);
    }

    /** @param list<int> $row */
    private function verdict(array $row, Settings $s): Verdict
    {
        [, $requests, $cost, $heavy] = $row + [0, 0, 0, 0];

        $reason = match (true) {
            $cost >= $s->limitCost => 'cost',
            $heavy >= $s->limitHeavy => 'heavy',
            $requests >= $s->limitRequests => 'rate',
            default => '',
        };

        return new Verdict($reason !== '', $reason, $requests, $cost, $heavy);
    }
}
