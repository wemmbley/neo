<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

use DateInterval;
use DateTimeInterface;
use Neo\Information\Memory\Engine\Structures;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;

/**
 * Хеши, множества и sorted set: клиентская часть {@see MemoryManager}.
 *
 * Всё считается внутри демона и атомарно: HINCRBY, ZINCRBY, пересечения множеств, агрегаты. Срок жизни и удаление
 * структур делают обычные {@see MemoryManager::expire()}, ttl(), delete(), keys(), flushPrefix().
 * В кластере структура живёт на узле своего ключа; операции над несколькими ключами требуют одного узла
 * (общий тег {…} в именах).
 *
 * Значения хеша: любые (как в put). Элементы множеств и sorted set: строки.
 */
trait ManagesStructures
{
    // ── Хеш ────────────────────────────────────────────────

    /**
     * Записать поле или несколько: hset('u', 'name', 'Иван') либо hset('u', ['name' => 'Иван', 'age' => 30]).
     *
     * @param string|array<string, mixed> $field
     * @return int сколько полей создано (перезаписанные не считаются)
     */
    public function hset(string $key, string|array $field, mixed $value = null): int
    {
        $pairs = is_array($field) ? $field : [$field => $value];
        $fields = [$key];

        foreach ($pairs as $name => $item) {
            $fields[] = (string) $name;
            $fields[] = Codec::encode($item);
        }

        return (int) ($this->call(Op::HSET, $fields, $key)[1][0] ?? 0);
    }

    /** Записать поле, только если его нет. */
    public function hsetnx(string $key, string $field, mixed $value): bool
    {
        return ($this->call(Op::HSETNX, [$key, $field, Codec::encode($value)], $key)[1][0] ?? '0') === '1';
    }

    public function hget(string $key, string $field, mixed $default = null): mixed
    {
        [$status, $fields] = $this->call(Op::HGET, [$key, $field], $key);

        return $status === Frame::OK ? Codec::decode((string) $fields[0]) : (($default instanceof \Closure) ? $default() : $default);
    }

    /**
     * @param list<string> $fields
     * @return array<string, mixed> отсутствующие поля в результат не попадают
     */
    public function hmget(string $key, array $fields): array
    {
        $fields = array_values(array_map('strval', $fields));
        $values = $this->call(Op::HMGET, [$key, ...$fields], $key)[1];
        $out = [];

        foreach ($fields as $i => $field) {
            if (($values[$i] ?? null) !== null) {
                $out[$field] = Codec::decode($values[$i]);
            }
        }

        return $out;
    }

    public function hdel(string $key, string ...$fields): int
    {
        return $fields === [] ? 0 : (int) ($this->call(Op::HDEL, [$key, ...$fields], $key)[1][0] ?? 0);
    }

    /** @return array<string, mixed> */
    public function hgetall(string $key): array
    {
        $flat = $this->call(Op::HGETALL, [$key], $key)[1];
        $all = [];

        for ($i = 0; $i + 1 < count($flat); $i += 2) {
            $all[(string) $flat[$i]] = Codec::decode((string) $flat[$i + 1]);
        }

        return $all;
    }

    /** @return list<string> */
    public function hkeys(string $key): array
    {
        return array_map('strval', array_keys($this->hgetall($key)));
    }

    /** @return list<mixed> */
    public function hvals(string $key): array
    {
        return array_values($this->hgetall($key));
    }

    public function hlen(string $key): int
    {
        return (int) ($this->call(Op::HLEN, [$key], $key)[1][0] ?? 0);
    }

    public function hexists(string $key, string $field): bool
    {
        return $this->call(Op::HGET, [$key, $field], $key)[0] === Frame::OK;
    }

    /** Атомарно прибавить к числовому полю (создаёт его). false — в поле не число. */
    public function hincrby(string $key, string $field, int|float $by = 1): int|float|false
    {
        [$status, $fields] = $this->call(Op::HINCRBY, [$key, $field, Codec::encode($by)], $key);

        return $status === Frame::OK ? Codec::decode((string) $fields[0]) : false;
    }

    // ── Множество ──────────────────────────────────────────

    /** @return int сколько элементов добавлено */
    public function sadd(string $key, string ...$members): int
    {
        return $members === [] ? 0 : (int) ($this->call(Op::SADD, [$key, ...$members], $key)[1][0] ?? 0);
    }

    public function srem(string $key, string ...$members): int
    {
        return $members === [] ? 0 : (int) ($this->call(Op::SREM, [$key, ...$members], $key)[1][0] ?? 0);
    }

    /** @return list<string> */
    public function smembers(string $key): array
    {
        return array_map('strval', $this->call(Op::SMEMBERS, [$key], $key)[1]);
    }

    public function sismember(string $key, string $member): bool
    {
        return ($this->call(Op::SISMEMBER, [$key, $member], $key)[1][0] ?? '0') === '1';
    }

    public function scard(string $key): int
    {
        return (int) ($this->call(Op::SCARD, [$key], $key)[1][0] ?? 0);
    }

    /** Достать и удалить случайные элементы. @return list<string> */
    public function spop(string $key, int $count = 1): array
    {
        return array_map('strval', $this->call(Op::SPOP, [$key, $count], $key)[1]);
    }

    /** @return list<string> */
    public function srandmember(string $key, int $count = 1): array
    {
        return array_map('strval', $this->call(Op::SRANDMEMBER, [$key, $count], $key)[1]);
    }

    /** @return list<string> */
    public function sinter(string ...$keys): array
    {
        return $this->setop('inter', '', $keys);
    }

    /** @return list<string> */
    public function sunion(string ...$keys): array
    {
        return $this->setop('union', '', $keys);
    }

    /** @return list<string> элементы первого множества, которых нет в остальных */
    public function sdiff(string ...$keys): array
    {
        return $this->setop('diff', '', $keys);
    }

    /** @return int размер результата, записанного в $destination */
    public function sinterstore(string $destination, string ...$keys): int
    {
        return (int) ($this->setop('inter', $destination, $keys)[0] ?? 0);
    }

    public function sunionstore(string $destination, string ...$keys): int
    {
        return (int) ($this->setop('union', $destination, $keys)[0] ?? 0);
    }

    public function sdiffstore(string $destination, string ...$keys): int
    {
        return (int) ($this->setop('diff', $destination, $keys)[0] ?? 0);
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    private function setop(string $op, string $destination, array $keys): array
    {
        if ($keys === []) {
            throw new MemoryException('Memory: не указаны множества.');
        }

        $node = $this->sameNode($destination === '' ? $keys : [...$keys, $destination]);

        return array_map('strval', $this->call(Op::SETOP, [$op, $destination, ...$keys], $node)[1]);
    }

    // ── Sorted set ─────────────────────────────────────────

    /**
     * Добавить/обновить элементы: zadd('top', 'Иван', 150) или zadd('top', ['Иван' => 150, 'Анна' => 90]).
     *
     * @param string|array<string, int|float> $member
     * @param bool $onlyNew не трогать существующие
     * @param bool $onlyExisting обновлять только существующие
     * @return int сколько элементов создано
     */
    public function zadd(string $key, string|array $member, int|float|null $score = null, bool $onlyNew = false, bool $onlyExisting = false): int
    {
        $pairs = is_array($member) ? $member : [$member => $score ?? throw new MemoryException('Memory: zadd без счёта.')];
        $fields = [($onlyNew ? 'n' : '') . ($onlyExisting ? 'x' : ''), $key];

        foreach ($pairs as $name => $value) {
            $fields[] = Structures::format((float) $value);
            $fields[] = (string) $name;
        }

        return (int) ($this->call(Op::ZADD, $fields, $key)[1][0] ?? 0);
    }

    public function zscore(string $key, string $member): ?float
    {
        [$status, $fields] = $this->call(Op::ZSCORE, [$key, $member], $key);

        return $status === Frame::OK ? Structures::score((string) $fields[0]) : null;
    }

    /** Атомарно прибавить к счёту (создаёт элемент). @return float новый счёт */
    public function zincrby(string $key, string $member, int|float $by = 1): float
    {
        return Structures::score((string) ($this->call(Op::ZINCRBY, [$key, Structures::format((float) $by), $member], $key)[1][0] ?? '0'));
    }

    public function zrem(string $key, string ...$members): int
    {
        return $members === [] ? 0 : (int) ($this->call(Op::ZREM, [$key, ...$members], $key)[1][0] ?? 0);
    }

    public function zcard(string $key): int
    {
        return (int) ($this->call(Op::ZCARD, [$key], $key)[1][0] ?? 0);
    }

    /** Место с нуля по возрастанию счёта; null — элемента нет. */
    public function zrank(string $key, string $member): ?int
    {
        [$status, $fields] = $this->call(Op::ZRANK, [$key, $member, 0], $key);

        return $status === Frame::OK ? (int) $fields[0] : null;
    }

    /** Место с нуля по убыванию счёта (0 — лидер). */
    public function zrevrank(string $key, string $member): ?int
    {
        [$status, $fields] = $this->call(Op::ZRANK, [$key, $member, 1], $key);

        return $status === Frame::OK ? (int) $fields[0] : null;
    }

    /**
     * Элементы по месту [start..stop] включительно (отрицательные — с конца): zrange('top', 0, 9).
     * С $withScores результат [элемент => счёт] (числовые имена PHP превратит в int-ключи).
     *
     * @return list<string>|array<string|int, float>
     */
    public function zrange(string $key, int $start = 0, int $stop = -1, bool $withScores = false): array
    {
        return $this->scored($this->call(Op::ZRANGE, [$key, $start, $stop, 0, (int) $withScores], $key)[1], $withScores);
    }

    /** Те же, от большего счёта к меньшему: zrevrange('top', 0, 9, true): топ-10. */
    public function zrevrange(string $key, int $start = 0, int $stop = -1, bool $withScores = false): array
    {
        return $this->scored($this->call(Op::ZRANGE, [$key, $start, $stop, 1, (int) $withScores], $key)[1], $withScores);
    }

    /**
     * Элементы со счётом в [min..max]: границы числом, '(5' (исключая), '-inf', '+inf'.
     * $limit > 0 берёт не больше $limit штук начиная с $offset.
     */
    public function zrangebyscore(string $key, int|float|string $min, int|float|string $max, bool $withScores = false, int $offset = 0, int $limit = 0): array
    {
        return $this->scored($this->call(Op::ZRANGEBYSCORE, [$key, $this->bound($min), $this->bound($max), 0, (int) $withScores, $offset, $limit], $key)[1], $withScores);
    }

    /** То же по убыванию счёта; границы в том же порядке (min, max). */
    public function zrevrangebyscore(string $key, int|float|string $min, int|float|string $max, bool $withScores = false, int $offset = 0, int $limit = 0): array
    {
        return $this->scored($this->call(Op::ZRANGEBYSCORE, [$key, $this->bound($min), $this->bound($max), 1, (int) $withScores, $offset, $limit], $key)[1], $withScores);
    }

    public function zcount(string $key, int|float|string $min = '-inf', int|float|string $max = '+inf'): int
    {
        return (int) ($this->call(Op::ZCOUNT, [$key, $this->bound($min), $this->bound($max)], $key)[1][0] ?? 0);
    }

    public function zremrangebyscore(string $key, int|float|string $min, int|float|string $max): int
    {
        return (int) ($this->call(Op::ZREMRANGEBYSCORE, [$key, $this->bound($min), $this->bound($max)], $key)[1][0] ?? 0);
    }

    public function zremrangebyrank(string $key, int $start, int $stop): int
    {
        return (int) ($this->call(Op::ZREMRANGEBYRANK, [$key, $start, $stop], $key)[1][0] ?? 0);
    }

    /** Достать и удалить count элементов с наименьшим счётом. @return array<string|int, float> */
    public function zpopmin(string $key, int $count = 1): array
    {
        return $this->scored($this->call(Op::ZPOP, [$key, $count, 0, 1], $key)[1], true);
    }

    /** Достать и удалить count элементов с наибольшим счётом. @return array<string|int, float> */
    public function zpopmax(string $key, int $count = 1): array
    {
        return $this->scored($this->call(Op::ZPOP, [$key, $count, 1, 1], $key)[1], true);
    }

    /**
     * Объединение (счета суммируются) в новый sorted set. $keys: список ключей или [ключ => вес].
     * Источниками могут быть и обычные множества (у каждого элемента счёт 1).
     *
     * @param array<int|string, mixed> $keys
     * @param string $aggregate sum | min | max
     * @return int размер результата
     */
    public function zunionstore(string $destination, array $keys, string $aggregate = 'sum'): int
    {
        return $this->zstore($destination, $keys, $aggregate, false);
    }

    /** Пересечение: в результате только элементы, есть во всех источниках. */
    public function zinterstore(string $destination, array $keys, string $aggregate = 'sum'): int
    {
        return $this->zstore($destination, $keys, $aggregate, true);
    }

    /** @param array<int|string, mixed> $keys */
    private function zstore(string $destination, array $keys, string $aggregate, bool $intersect): int
    {
        $names = [];
        $weights = [];

        foreach ($keys as $k => $v) {
            if (is_int($k)) {
                $names[] = (string) $v;
                $weights[] = '1';
            } else {
                $names[] = (string) $k;
                $weights[] = Structures::format((float) $v);
            }
        }

        $node = $this->sameNode([...$names, $destination]);

        return (int) ($this->call(Op::ZSTORE, [$destination, (int) $intersect, $aggregate, count($names), ...$names, ...$weights], $node)[1][0] ?? 0);
    }

    // ── Подсчёты и тип ─────────────────────────────────────

    /**
     * Считает внутри демона, без выгрузки данных: count | sum | min | max | avg.
     * Хеш: по числовым значениям; sorted set: по счетам; set: count. null — для min/max/avg пустого набора.
     */
    public function aggregate(string $key, string $function = 'sum'): int|float|null
    {
        $raw = $this->call(Op::AGG, [$key, $function], $key)[1][0] ?? null;

        return $raw === null ? null : Codec::decode($raw);
    }

    /** string | hash | set | zset | none */
    public function type(string $key): string
    {
        $type = (string) ($this->call(Op::TYPE, [$key], $key)[1][0] ?? 'none');

        if ($type === 'none') {
            return $this->has($key) ? 'string' : 'none';
        }

        return $type;
    }

    /**
     * @param list<string|null> $flat
     * @return list<string>|array<string|int, float>
     */
    private function scored(array $flat, bool $withScores): array
    {
        if (!$withScores) {
            return array_map('strval', $flat);
        }

        $out = [];

        for ($i = 0; $i + 1 < count($flat); $i += 2) {
            $out[(string) $flat[$i]] = Structures::score((string) $flat[$i + 1]);
        }

        return $out;
    }

    private function bound(int|float|string $value): string
    {
        return is_string($value) ? $value : Structures::format((float) $value);
    }
}
