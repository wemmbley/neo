<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

use Neo\Security\Ddos\Store\Store;

/**
 * Память о посетителях: пометка «нежелательный» (на 24 часа), счётчик запросов для «капча каждый N-й»
 * и счётчик неверных ответов на капчу. Детектор пишет сюда, Gate читает: они не знают друг о друге.
 */
final class Reputation
{
    public function __construct(private readonly Store $store) {}

    public function flaggedUntil(string $ip, int $now): int
    {
        $until = (int) ($this->store->get('f:' . $ip)[0] ?? 0);

        return $until > $now ? $until : 0;
    }

    public function flag(string $ip, int $now, int $ttl): void
    {
        $this->store->update('f:' . $ip, static fn (array $r): array => [max((int) ($r[0] ?? 0), $now + $ttl), (int) ($r[1] ?? 0)], $ttl + 60);
    }

    /** Считает запрос помеченного посетителя; true, если именно сейчас пора показать капчу (1-й, N+1-й, ...). */
    public function dueForChallenge(string $ip, int $now, int $every): bool
    {
        $count = 0;

        $this->store->update('f:' . $ip, static function (array $r) use (&$count, $now): array {
            $count = (int) ($r[1] ?? 0) + 1;

            return [(int) ($r[0] ?? 0), $count];
        }, 86400 + 60);

        return ($count - 1) % max(1, $every) === 0;
    }

    public function captchaLocked(string $ip, int $now, int $max): bool
    {
        $r = $this->store->get('x:' . $ip);

        return $r !== [] && $r[0] > $now && ($r[1] ?? 0) >= $max;
    }

    public function captchaFailed(string $ip, int $now): void
    {
        $this->store->update('x:' . $ip, static fn (array $r): array => ($r !== [] && ($r[0] ?? 0) > $now) ? [$r[0], $r[1] + 1] : [$now + 60, 1], 120);
    }

    /** После верного ответа: счётчики нагрузки и ошибок обнуляются. Пометка «нежелательный» остаётся. */
    public function solved(string $ip): void
    {
        $this->store->forget('x:' . $ip);
        $this->store->forget('w:' . $ip);
    }
}
