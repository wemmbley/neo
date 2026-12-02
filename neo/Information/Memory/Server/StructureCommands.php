<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Server;

use Neo\Information\Memory\Codec;
use Neo\Information\Memory\Engine\Structures;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;

/**
 * Операции над хешами, множествами и sorted set: поля кадра → вызовы {@see Structures} → тело ответа.
 *
 * Хеш хранит значения в формате Codec (число, строка, массив…), поэтому HINCRBY работает по числам,
 * а клиент получает обратно свои типы. Элементы множеств и sorted set: сырые строки.
 */
final class StructureCommands
{
    public function __construct(private readonly Structures $s) {}

    /**
     * @param list<string|null> $f
     */
    public function handle(int $op, array $f): string
    {
        switch ($op) {
            // ── Хеш ────────────────────────────────────────
            case Op::HSET:
            case Op::HSETNX:
                $key = $this->key($f);
                $pairs = $this->strings(array_slice($f, 1));

                if (count($pairs) < 2 || count($pairs) % 2 !== 0) {
                    throw new MemoryException('HSET: нужны пары «поле, значение».');
                }

                return Frame::body(Frame::OK, [$this->s->hset($key, $pairs, $op === Op::HSETNX)]);

            case Op::HGET:
                $value = $this->s->hget($this->key($f), (string) ($f[1] ?? ''));

                return $value === null ? Frame::body(Frame::MISS) : Frame::body(Frame::OK, [$value]);

            case Op::HMGET:
                $key = $this->key($f);

                return Frame::body(Frame::OK, array_map(fn (?string $field): ?string => $this->s->hget($key, (string) $field), array_slice($f, 1)));

            case Op::HDEL:
                return Frame::body(Frame::OK, [$this->s->hdel($this->key($f), $this->strings(array_slice($f, 1)))]);

            case Op::HGETALL:
                $out = [];

                foreach ($this->s->hgetall($this->key($f)) as $field => $value) {
                    $out[] = $field;
                    $out[] = $value;
                }

                return Frame::body(Frame::OK, $out);

            case Op::HLEN:
                return Frame::body(Frame::OK, [$this->s->hlen($this->key($f))]);

            case Op::HINCRBY:
                $sum = $this->s->hincrby($this->key($f), (string) ($f[1] ?? ''), (string) ($f[2] ?? ''));

                return $sum === null ? Frame::body(Frame::MISS) : Frame::body(Frame::OK, [$sum]);

            // ── Множество ──────────────────────────────────
            case Op::SADD:
                return Frame::body(Frame::OK, [$this->s->sadd($this->key($f), $this->strings(array_slice($f, 1)))]);

            case Op::SREM:
                return Frame::body(Frame::OK, [$this->s->srem($this->key($f), $this->strings(array_slice($f, 1)))]);

            case Op::SMEMBERS:
                return Frame::body(Frame::OK, $this->s->smembers($this->key($f)));

            case Op::SISMEMBER:
                return Frame::body(Frame::OK, [$this->s->sismember($this->key($f), (string) ($f[1] ?? '')) ? 1 : 0]);

            case Op::SCARD:
                return Frame::body(Frame::OK, [$this->s->scard($this->key($f))]);

            case Op::SPOP:
                return Frame::body(Frame::OK, $this->s->spop($this->key($f), (int) ($f[1] ?? 1)));

            case Op::SRANDMEMBER:
                return Frame::body(Frame::OK, $this->s->srandmember($this->key($f), (int) ($f[1] ?? 1)));

            case Op::SETOP:
                # поля: операция, куда сохранить (пусто — вернуть), ключи…
                $members = $this->s->setop((string) ($f[0] ?? ''), $this->strings(array_slice($f, 2)));
                $destination = (string) ($f[1] ?? '');

                if ($destination !== '') {
                    return Frame::body(Frame::OK, [$this->s->sreplace($destination, $members)]);
                }

                return Frame::body(Frame::OK, $members);

            // ── Sorted set ─────────────────────────────────
            case Op::ZADD:
                # поля: флаги (n — только новые, x — только существующие), ключ, счёт, элемент…
                $flags = (string) ($f[0] ?? '');
                $key = $this->key($f, 1);
                $pairs = $this->strings(array_slice($f, 2));

                if (count($pairs) < 2 || count($pairs) % 2 !== 0) {
                    throw new MemoryException('ZADD: нужны пары «счёт, элемент».');
                }

                return Frame::body(Frame::OK, [$this->s->zadd($key, $pairs, str_contains($flags, 'n'), str_contains($flags, 'x'))]);

            case Op::ZREM:
                return Frame::body(Frame::OK, [$this->s->zrem($this->key($f), $this->strings(array_slice($f, 1)))]);

            case Op::ZSCORE:
                $score = $this->s->zscore($this->key($f), (string) ($f[1] ?? ''));

                return $score === null ? Frame::body(Frame::MISS) : Frame::body(Frame::OK, [Structures::format($score)]);

            case Op::ZINCRBY:
                return Frame::body(Frame::OK, [Structures::format($this->s->zincrby($this->key($f), (string) ($f[2] ?? ''), (string) ($f[1] ?? '0')))]);

            case Op::ZCARD:
                return Frame::body(Frame::OK, [$this->s->zcard($this->key($f))]);

            case Op::ZRANK:
                $rank = $this->s->zrank($this->key($f), (string) ($f[1] ?? ''), ($f[2] ?? '0') === '1');

                return $rank === null ? Frame::body(Frame::MISS) : Frame::body(Frame::OK, [$rank]);

            case Op::ZRANGE:
                return $this->pairs(
                    $this->s->zrange($this->key($f), (int) ($f[1] ?? 0), (int) ($f[2] ?? -1), ($f[3] ?? '0') === '1'),
                    ($f[4] ?? '0') === '1',
                );

            case Op::ZRANGEBYSCORE:
                return $this->pairs(
                    $this->s->zrangebyscore($this->key($f), (string) ($f[1] ?? '-inf'), (string) ($f[2] ?? '+inf'), ($f[3] ?? '0') === '1', (int) ($f[5] ?? 0), (int) ($f[6] ?? 0)),
                    ($f[4] ?? '0') === '1',
                );

            case Op::ZCOUNT:
                return Frame::body(Frame::OK, [$this->s->zcount($this->key($f), (string) ($f[1] ?? '-inf'), (string) ($f[2] ?? '+inf'))]);

            case Op::ZREMRANGEBYSCORE:
                return Frame::body(Frame::OK, [$this->s->zremrangebyscore($this->key($f), (string) ($f[1] ?? '-inf'), (string) ($f[2] ?? '+inf'))]);

            case Op::ZREMRANGEBYRANK:
                return Frame::body(Frame::OK, [$this->s->zremrangebyrank($this->key($f), (int) ($f[1] ?? 0), (int) ($f[2] ?? -1))]);

            case Op::ZPOP:
                return $this->pairs($this->s->zpop($this->key($f), (int) ($f[1] ?? 1), ($f[2] ?? '0') === '1'), ($f[3] ?? '1') === '1');

            case Op::ZSTORE:
                # поля: куда, пересечение(1)/объединение(0), агрегат, число ключей, ключи…, веса…
                $destination = $this->key($f);
                $n = (int) ($f[3] ?? 0);
                $keys = $this->strings(array_slice($f, 4, $n));
                $weights = array_map(static fn (?string $w): float => Structures::score((string) $w), array_slice($f, 4 + $n));

                if ($keys === []) {
                    throw new MemoryException('ZSTORE: не указаны ключи.');
                }

                return Frame::body(Frame::OK, [$this->s->zstore($destination, $keys, $weights, (string) ($f[2] ?? 'sum'), ($f[1] ?? '0') === '1')]);

            // ── Подсчёты, тип ──────────────────────────────
            case Op::AGG:
                $result = $this->s->aggregate($this->key($f), (string) ($f[1] ?? 'count'));

                return Frame::body(Frame::OK, [
                    $result['value'] === null ? null : Codec::encode($result['value']),
                    $result['count'],
                ]);

            case Op::TYPE:
                return Frame::body(Frame::OK, [match ($this->s->kind($this->key($f))) {
                    Structures::HASH => 'hash',
                    Structures::SET => 'set',
                    Structures::ZSET => 'zset',
                    default => 'none',
                }]);
        }

        throw new MemoryException('Неизвестная операция 0x' . dechex($op) . '.');
    }

    /**
     * @param list<array{0: string, 1: float}> $rows
     */
    private function pairs(array $rows, bool $withScores): string
    {
        $out = [];

        foreach ($rows as [$member, $score]) {
            $out[] = $member;

            if ($withScores) {
                $out[] = Structures::format($score);
            }
        }

        return Frame::body(Frame::OK, $out);
    }

    /** @param list<string|null> $f */
    private function key(array $f, int $i = 0): string
    {
        $key = $f[$i] ?? null;

        if ($key === null || $key === '') {
            throw new MemoryException('Ключ не может быть пустым.');
        }

        return $key;
    }

    /**
     * @param list<string|null> $fields
     * @return list<string>
     */
    private function strings(array $fields): array
    {
        return array_map(static fn (?string $v): string => (string) $v, $fields);
    }
}
