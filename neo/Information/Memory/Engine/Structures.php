<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Engine;

use Neo\Information\Memory\Codec;
use Neo\Information\Memory\Exceptions\MemoryException;

/**
 * Структуры данных демона: хеши, множества и упорядоченные множества (sorted set).
 *
 * Живут в куче PHP демона (в shm только строки: у структур нет плоской раскладки), поэтому:
 *  - вся работа атомарна (цикл событий однопоточный) и считается внутри демона: HINCRBY, ZINCRBY, пересечения, агрегаты;
 *  - от падения демона их спасает sqlite-снимок (см. Snapshot), а не shm;
 *  - читать их можно только через демона (прямого чтения из shm для них нет).
 *
 * Хеш: поле => закодированное значение ({@see Codec}). Множество: элемент => true. Упорядоченное: элемент => счёт,
 * плюс два выровненных списка (элементы и счета, по возрастанию счёта, при равенстве по байтам элемента),
 * которые обновляются вставкой по бинарному поиску: ранги и диапазоны не требуют пересортировки.
 *
 * Имя ключа общее с обычными строками (демон не даёт занять один ключ двум типам).
 * Пустая структура исчезает, как в Redis.
 */
final class Structures
{
    public const string HASH = 'h';
    public const string SET = 's';
    public const string ZSET = 'z';

    /** @var array<string, array{t: string, v: array<string|int, mixed>, x: int, b: list<array{o: list<string>, c: list<float>}>}> */
    private array $items = [];

    /** @var array<string, true> */
    private array $dirty = [];

    private bool $flushed = false;

    /** @var \Closure(): int */
    private \Closure $clock;

    public function __construct(private readonly int $maxItems = 5_000_000, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    // ── Общее ──────────────────────────────────────────────

    public function has(string $key): bool
    {
        return $this->alive($key);
    }

    public function kind(string $key): ?string
    {
        return $this->alive($key) ? $this->items[$key]['t'] : null;
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** Суммарное число элементов во всех структурах. */
    public function elements(): int
    {
        $n = 0;

        foreach ($this->items as $item) {
            $n += count($item['v']);
        }

        return $n;
    }

    public function delete(string $key): bool
    {
        if (!isset($this->items[$key])) {
            return false;
        }

        unset($this->items[$key]);
        $this->dirty[$key] = true;

        return true;
    }

    public function expire(string $key, int $expires): bool
    {
        if (!$this->alive($key)) {
            return false;
        }

        $this->items[$key]['x'] = $expires;
        $this->dirty[$key] = true;

        return true;
    }

    /** Срок (unix time, 0 — вечно) или null, если структуры нет. */
    public function expiresAt(string $key): ?int
    {
        return $this->alive($key) ? $this->items[$key]['x'] : null;
    }

    /** @return list<string> */
    public function keys(string $prefix = ''): array
    {
        $now = ($this->clock)();
        $keys = [];

        foreach ($this->items as $key => $item) {
            if (($item['x'] === 0 || $item['x'] > $now) && ($prefix === '' || str_starts_with((string) $key, $prefix))) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /** @return list<string> удалённые ключи */
    public function deletePrefix(string $prefix): array
    {
        $removed = [];

        foreach (array_keys($this->items) as $key) {
            if (str_starts_with((string) $key, $prefix)) {
                unset($this->items[$key]);
                $this->dirty[(string) $key] = true;
                $removed[] = (string) $key;
            }
        }

        return $removed;
    }

    public function flush(): int
    {
        $count = count($this->items);
        $this->items = [];
        $this->dirty = [];
        $this->flushed = true;

        return $count;
    }

    /** @return list<string> удалённые просроченные ключи */
    public function prune(): array
    {
        $now = ($this->clock)();
        $removed = [];

        foreach ($this->items as $key => $item) {
            if ($item['x'] !== 0 && $item['x'] <= $now) {
                unset($this->items[$key]);
                $this->dirty[(string) $key] = true;
                $removed[] = (string) $key;
            }
        }

        return $removed;
    }

    /** @return array{flushed: bool, keys: list<string>} */
    public function takeDirty(): array
    {
        $taken = ['flushed' => $this->flushed, 'keys' => array_map('strval', array_keys($this->dirty))];
        $this->dirty = [];
        $this->flushed = false;

        return $taken;
    }

    public function touch(string $key): void
    {
        $this->dirty[$key] = true;
    }

    /**
     * Содержимое для снимка: [тип, данные, срок] или null, если структуры нет.
     *
     * @return array{0: string, 1: array<string|int, mixed>, 2: int}|null
     */
    public function export(string $key): ?array
    {
        return $this->alive($key) ? [$this->items[$key]['t'], $this->items[$key]['v'], $this->items[$key]['x']] : null;
    }

    /** @param array<string|int, mixed> $data */
    public function import(string $key, string $type, array $data, int $expires): void
    {
        if (!in_array($type, [self::HASH, self::SET, self::ZSET], true) || $data === []) {
            return;
        }

        $this->items[$key] = ['t' => $type, 'v' => $data, 'x' => $expires, 'b' => []];

        if ($type === self::ZSET) {
            $this->reindex($key);
        }
    }

    // ── Хеш ────────────────────────────────────────────────

    /**
     * @param list<string> $pairs поле, значение, поле, значение…
     * @return int сколько полей создано (а не перезаписано)
     */
    public function hset(string $key, array $pairs, bool $onlyNew = false): int
    {
        $this->room($key, intdiv(count($pairs), 2));
        $item = &$this->open($key, self::HASH, true);
        $added = 0;

        for ($i = 0; $i + 1 < count($pairs); $i += 2) {
            $field = $pairs[$i];

            if (isset($item['v'][$field])) {
                if ($onlyNew) {
                    continue;
                }
            } else {
                $added++;
            }

            $item['v'][$field] = $pairs[$i + 1];
        }

        $this->dirty[$key] = true;

        return $added;
    }

    public function hget(string $key, string $field): ?string
    {
        $item = $this->peek($key, self::HASH);

        return $item === null ? null : (isset($item['v'][$field]) ? (string) $item['v'][$field] : null);
    }

    /** @return array<string, string> */
    public function hgetall(string $key): array
    {
        $item = $this->peek($key, self::HASH);
        $all = [];

        foreach ($item['v'] ?? [] as $field => $value) {
            $all[(string) $field] = (string) $value;
        }

        return $all;
    }

    public function hdel(string $key, array $fields): int
    {
        if ($this->peek($key, self::HASH) === null) {
            return 0;
        }

        $removed = 0;

        foreach ($fields as $field) {
            if (isset($this->items[$key]['v'][$field])) {
                unset($this->items[$key]['v'][$field]);
                $removed++;
            }
        }

        $this->settle($key);

        return $removed;
    }

    public function hlen(string $key): int
    {
        return count($this->peek($key, self::HASH)['v'] ?? []);
    }

    /** Атомарно прибавить к числовому полю (создаёт его). null — в поле не число. */
    public function hincrby(string $key, string $field, string $deltaRaw): ?string
    {
        if (Codec::number($deltaRaw) === null) {
            return null;
        }

        $item = $this->peek($key, self::HASH);
        $current = $item['v'][$field] ?? null;
        unset($item);
        $sum = $current === null ? $deltaRaw : Codec::add((string) $current, $deltaRaw);

        if ($sum === null) {
            return null;
        }

        $this->hset($key, [$field, $sum]);

        return $sum;
    }

    // ── Множество ──────────────────────────────────────────

    /** @param list<string> $members */
    public function sadd(string $key, array $members): int
    {
        $this->room($key, count($members));
        $item = &$this->open($key, self::SET, true);
        $added = 0;

        foreach ($members as $member) {
            if (!isset($item['v'][$member])) {
                $item['v'][$member] = true;
                $added++;
            }
        }

        $this->dirty[$key] = true;

        return $added;
    }

    /** @param list<string> $members */
    public function srem(string $key, array $members): int
    {
        if ($this->peek($key, self::SET) === null) {
            return 0;
        }

        $removed = 0;

        foreach ($members as $member) {
            if (isset($this->items[$key]['v'][$member])) {
                unset($this->items[$key]['v'][$member]);
                $removed++;
            }
        }

        $this->settle($key);

        return $removed;
    }

    /** @return list<string> */
    public function smembers(string $key): array
    {
        return array_map('strval', array_keys($this->peek($key, self::SET)['v'] ?? []));
    }

    public function sismember(string $key, string $member): bool
    {
        return isset($this->peek($key, self::SET)['v'][$member]);
    }

    public function scard(string $key): int
    {
        return count($this->peek($key, self::SET)['v'] ?? []);
    }

    /** @return list<string> */
    public function spop(string $key, int $count = 1): array
    {
        $item = $this->peek($key, self::SET);

        if ($item === null) {
            return [];
        }

        $take = min(max(1, $count), count($item['v']));
        $picked = (array) array_rand($item['v'], $take);
        unset($item); # пока копия жива, первая же запись скопировала бы весь массив
        $out = [];

        foreach ($picked as $member) {
            unset($this->items[$key]['v'][$member]);
            $out[] = (string) $member;
        }

        $this->settle($key);

        return $out;
    }

    /** @return list<string> */
    public function srandmember(string $key, int $count = 1): array
    {
        $item = $this->peek($key, self::SET);

        if ($item === null) {
            return [];
        }

        return array_map('strval', (array) array_rand($item['v'], min(max(1, $count), count($item['v']))));
    }

    /**
     * Пересечение, объединение или разность множеств.
     *
     * @param list<string> $keys
     * @return list<string>
     */
    public function setop(string $op, array $keys): array
    {
        $sets = [];

        foreach ($keys as $key) {
            $sets[] = $this->peek($key, self::SET)['v'] ?? [];
        }

        if ($sets === []) {
            return [];
        }

        $result = match ($op) {
            'inter' => array_intersect_key(...$sets),
            'union' => array_replace(...$sets),
            'diff' => array_diff_key(...$sets),
            default => throw new MemoryException("Неизвестная операция над множествами «{$op}»."),
        };

        return array_map('strval', array_keys($result));
    }

    /** @param list<string> $members */
    public function sreplace(string $key, array $members): int
    {
        $this->delete($key);

        return $members === [] ? 0 : $this->sadd($key, $members);
    }

    // ── Упорядоченное множество ────────────────────────────

    /**
     * @param list<string> $pairs счёт, элемент, счёт, элемент…
     * @return int сколько элементов создано (обновлённые не считаются)
     */
    public function zadd(string $key, array $pairs, bool $onlyNew = false, bool $onlyExisting = false): int
    {
        $this->room($key, intdiv(count($pairs), 2));

        # Счета проверяются до создания: ошибка не должна оставить пустую структуру.
        $scores = [];

        for ($i = 0; $i + 1 < count($pairs); $i += 2) {
            $scores[$i] = self::score($pairs[$i]);
        }

        $item = &$this->open($key, self::ZSET, !$onlyExisting);

        if ($item === null) {
            return 0;
        }

        $added = 0;

        for ($i = 0; $i + 1 < count($pairs); $i += 2) {
            $score = $scores[$i];
            $member = $pairs[$i + 1];
            $exists = isset($item['v'][$member]);

            if (($exists && $onlyNew) || (!$exists && $onlyExisting)) {
                continue;
            }

            if ($exists) {
                if ($item['v'][$member] === $score) {
                    continue;
                }

                $this->zremove($item, $member);
            } else {
                $added++;
            }

            $this->zinsert($item, $member, $score);
        }

        $this->dirty[$key] = true;

        return $added;
    }

    public function zscore(string $key, string $member): ?float
    {
        $item = $this->peek($key, self::ZSET);

        return $item !== null && isset($item['v'][$member]) ? $item['v'][$member] : null;
    }

    public function zincrby(string $key, string $member, string $delta): float
    {
        $by = self::score($delta);
        $current = $this->zscore($key, $member) ?? 0.0;
        $next = $current + $by;

        if (is_nan($next)) {
            throw new MemoryException('Результат ZINCRBY не число (inf + -inf).');
        }

        $this->zadd($key, [self::format($next), $member]);

        return $next;
    }

    /** @param list<string> $members */
    public function zrem(string $key, array $members): int
    {
        if ($this->peek($key, self::ZSET) === null) {
            return 0;
        }

        $removed = 0;

        foreach ($members as $member) {
            if (isset($this->items[$key]['v'][$member])) {
                $this->zremove($this->items[$key], $member);
                $removed++;
            }
        }

        $this->settle($key);

        return $removed;
    }

    public function zcard(string $key): int
    {
        return count($this->peek($key, self::ZSET)['v'] ?? []);
    }

    /** Место элемента (с нуля), по возрастанию счёта или по убыванию. */
    public function zrank(string $key, string $member, bool $reverse = false): ?int
    {
        $item = $this->peek($key, self::ZSET);

        if ($item === null || !isset($item['v'][$member])) {
            return null;
        }

        $position = $this->lower($item, $item['v'][$member], $member);

        return $reverse ? count($item['v']) - 1 - $position : $position;
    }

    /**
     * Элементы по месту [start..stop] (отрицательные считаются с конца, включительно).
     *
     * @return list<array{0: string, 1: float}>
     */
    public function zrange(string $key, int $start, int $stop, bool $reverse = false): array
    {
        $item = $this->peek($key, self::ZSET);

        if ($item === null) {
            return [];
        }

        $n = count($item['v']);
        $start = $start < 0 ? max(0, $n + $start) : $start;
        $stop = $stop < 0 ? $n + $stop : min($stop, $n - 1);

        if ($start > $stop || $start >= $n) {
            return [];
        }

        if ($reverse) {
            # Места считаются от лидера: переводим в индексы по возрастанию.
            [$start, $stop] = [$n - 1 - $stop, $n - 1 - $start];
        }

        return $this->slice($item, $start, $stop - $start + 1, $reverse);
    }

    /**
     * Элементы со счётом в [min..max]; границы «(5» исключают значение, «-inf»/«+inf» — без ограничения.
     *
     * @return list<array{0: string, 1: float}>
     */
    public function zrangebyscore(string $key, string $min, string $max, bool $reverse = false, int $offset = 0, int $count = 0): array
    {
        $item = $this->peek($key, self::ZSET);

        if ($item === null) {
            return [];
        }

        [$from, $to] = $this->between($item, $min, $max);

        if ($from > $to) {
            return [];
        }

        $total = $to - $from + 1;
        $offset = max(0, $offset);

        if ($offset >= $total) {
            return [];
        }

        $take = $count > 0 ? min($count, $total - $offset) : $total - $offset;

        if (!$reverse) {
            return $this->slice($item, $from + $offset, $take, false);
        }

        # В обратном порядке отсчёт идёт от верхней границы.
        return $this->slice($item, $to - $offset - $take + 1, $take, true);
    }

    public function zcount(string $key, string $min, string $max): int
    {
        $item = $this->peek($key, self::ZSET);

        if ($item === null) {
            return 0;
        }

        [$from, $to] = $this->between($item, $min, $max);

        return max(0, $to - $from + 1);
    }

    public function zremrangebyscore(string $key, string $min, string $max): int
    {
        $item = $this->peek($key, self::ZSET);

        if ($item === null) {
            return 0;
        }

        [$from, $to] = $this->between($item, $min, $max);

        return $this->cut($key, $from, $to);
    }

    public function zremrangebyrank(string $key, int $start, int $stop): int
    {
        $item = $this->peek($key, self::ZSET);

        if ($item === null) {
            return 0;
        }

        $n = count($item['v']);
        $start = $start < 0 ? max(0, $n + $start) : $start;
        $stop = $stop < 0 ? $n + $stop : min($stop, $n - 1);

        return $start > $stop ? 0 : $this->cut($key, $start, $stop);
    }

    /**
     * Достать и удалить count элементов с краю.
     *
     * @return list<array{0: string, 1: float}>
     */
    public function zpop(string $key, int $count, bool $max): array
    {
        $taken = $this->zrange($key, 0, max(1, $count) - 1, $max);

        foreach ($taken as [$member]) {
            $this->zrem($key, [$member]);
        }

        return $taken;
    }

    /**
     * Объединение/пересечение с весами, результат пишется в $destination (перезаписывая его).
     *
     * @param list<string> $keys источники: упорядоченные множества или обычные множества (счёт 1)
     * @param list<float> $weights
     * @return int размер результата
     */
    public function zstore(string $destination, array $keys, array $weights, string $aggregate, bool $intersect): int
    {
        $maps = [];

        foreach ($keys as $i => $key) {
            $kind = $this->kind($key);
            $map = [];

            if ($kind === self::ZSET) {
                $map = $this->items[$key]['v'];
            } elseif ($kind === self::SET) {
                $map = array_fill_keys(array_keys($this->items[$key]['v']), 1.0);
            } elseif ($kind !== null) {
                throw new MemoryException('WRONGTYPE: «' . $key . '» не sorted set и не set.');
            }

            $w = $weights[$i] ?? 1.0;

            foreach ($map as $member => $score) {
                $map[$member] = $score * $w;
            }

            $maps[] = $map;
        }

        $result = [];

        foreach ($maps as $i => $map) {
            foreach ($map as $member => $score) {
                if ($intersect) {
                    if ($i !== 0) {
                        continue;
                    }

                    $all = true;

                    foreach ($maps as $other) {
                        if (!isset($other[$member])) {
                            $all = false;

                            break;
                        }
                    }

                    if (!$all) {
                        continue;
                    }

                    $scores = array_map(static fn (array $m): float => $m[$member], $maps);
                    $result[$member] = self::combine($scores, $aggregate);
                } elseif (!isset($result[$member])) {
                    $scores = [];

                    foreach ($maps as $other) {
                        if (isset($other[$member])) {
                            $scores[] = $other[$member];
                        }
                    }

                    $result[$member] = self::combine($scores, $aggregate);
                }
            }
        }

        $this->delete($destination);

        if ($result === []) {
            return 0;
        }

        $this->room($destination, count($result));
        $item = &$this->open($destination, self::ZSET, true);

        foreach ($result as $member => $score) {
            $this->zinsert($item, (string) $member, $score);
        }

        $this->dirty[$destination] = true;

        return count($result);
    }

    // ── Подсчёты внутри демона ─────────────────────────────

    /**
     * Агрегат над значениями структуры: count | sum | min | max | avg.
     * Хеш: числовые значения (i/d); sorted set: счета; set: только count.
     *
     * @return array{value: int|float|null, count: int}
     */
    public function aggregate(string $key, string $function): array
    {
        $item = $this->peek($key, null);

        if ($item === null) {
            return ['value' => null, 'count' => 0];
        }

        $numbers = [];

        if ($item['t'] === self::ZSET) {
            $numbers = array_values($item['v']);
        } elseif ($item['t'] === self::HASH) {
            foreach ($item['v'] as $raw) {
                $number = Codec::number((string) $raw);

                if ($number !== null) {
                    $numbers[] = $number;
                }
            }
        } else {
            $numbers = array_fill(0, count($item['v']), 1);
        }

        $count = count($numbers);

        $value = match ($function) {
            'count' => count($item['v']),
            'sum' => $count === 0 ? 0 : array_sum($numbers),
            'min' => $count === 0 ? null : min($numbers),
            'max' => $count === 0 ? null : max($numbers),
            'avg' => $count === 0 ? null : array_sum($numbers) / $count,
            default => throw new MemoryException("Неизвестный агрегат «{$function}» (count, sum, min, max, avg)."),
        };

        return ['value' => $value, 'count' => $count];
    }

    public static function score(string $text): float
    {
        $t = strtolower(trim($text));

        if ($t === 'inf' || $t === '+inf') {
            return INF;
        }

        if ($t === '-inf') {
            return -INF;
        }

        if (!is_numeric($t)) {
            throw new MemoryException("Счёт «{$text}» не число.");
        }

        return (float) $t;
    }

    public static function format(float $score): string
    {
        if (is_infinite($score)) {
            return $score > 0 ? '+inf' : '-inf';
        }

        $text = json_encode($score);

        return $text === false ? (string) $score : $text;
    }

    // ── Внутренности ───────────────────────────────────────

    private function alive(string $key): bool
    {
        if (!isset($this->items[$key])) {
            return false;
        }

        $x = $this->items[$key]['x'];

        if ($x !== 0 && $x <= ($this->clock)()) {
            unset($this->items[$key]);
            $this->dirty[$key] = true;

            return false;
        }

        return true;
    }

    /**
     * Структура для чтения: null, если нет; MemoryException, если тип не тот ($type = null: любой).
     *
     * @return array{t: string, v: array<string|int, mixed>, x: int, b: list<array{o: list<string>, c: list<float>}>}|null
     */
    private function peek(string $key, ?string $type): ?array
    {
        if (!$this->alive($key)) {
            return null;
        }

        $item = $this->items[$key];

        if ($type !== null && $item['t'] !== $type) {
            throw new MemoryException("WRONGTYPE: «{$key}» хранит " . self::label($item['t']) . ', а нужен ' . self::label($type) . '.');
        }

        return $item;
    }

    /**
     * Ссылка на структуру для записи; создаёт, если можно.
     *
     * @return array{t: string, v: array<string|int, mixed>, x: int, b: list<array{o: list<string>, c: list<float>}>}|null
     */
    private function &open(string $key, string $type, bool $create): ?array
    {
        $none = null;

        if (!$this->alive($key)) {
            if (!$create) {
                return $none;
            }

            $this->items[$key] = ['t' => $type, 'v' => [], 'x' => 0, 'b' => []];
        } elseif ($this->items[$key]['t'] !== $type) {
            throw new MemoryException("WRONGTYPE: «{$key}» хранит " . self::label($this->items[$key]['t']) . ', а нужен ' . self::label($type) . '.');
        }

        return $this->items[$key];
    }

    private function room(string $key, int $adding): void
    {
        if ($this->elements() + $adding > $this->maxItems) {
            throw new \Neo\Information\Memory\Exceptions\MemoryFullException("Memory: в структурах уже {$this->maxItems} элементов (memory.structures.max_items).");
        }
    }

    /** Убрать пустую структуру. */
    private function settle(string $key): void
    {
        if (isset($this->items[$key]) && $this->items[$key]['v'] === []) {
            unset($this->items[$key]);
        }

        $this->dirty[$key] = true;
    }

    public static function label(string $type): string
    {
        return match ($type) {
            self::HASH => 'hash',
            self::SET => 'set',
            default => 'sorted set',
        };
    }

    private static function combine(array $scores, string $aggregate): float
    {
        return match ($aggregate) {
            'min' => min($scores),
            'max' => max($scores),
            default => array_sum($scores),
        };
    }

    // — sorted set: блоки отсортированных пар (sqrt-декомпозиция) —
    //
    // Элементы лежат в блоках до BLOCK штук; блок — два выровненных списка (элементы и счета). Вставка и удаление
    // сдвигают только свой блок, поиск — два бинарных поиска (по блокам и внутри блока), ранг — сумма размеров блоков.
    // Цельный список упёрся бы в O(n) на каждую вставку (array_splice пересобирает массив целиком).

    private const int BLOCK = 512;

    /** (c, o) строго меньше (score, member)? */
    private static function before(float $c, string $o, float $score, string $member): bool
    {
        return $c < $score || ($c === $score && strcmp($o, $member) < 0);
    }

    /**
     * Блок и место в нём, куда встаёт (score, member): первый элемент >= (score, member).
     *
     * @return array{0: int, 1: int}
     */
    private function locate(array $blocks, float $score, string $member): array
    {
        $nb = count($blocks);

        if ($nb === 0) {
            return [0, 0];
        }

        $lo = 0;
        $hi = $nb;

        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            $last = count($blocks[$mid]['c']) - 1;

            if (self::before($blocks[$mid]['c'][$last], $blocks[$mid]['o'][$last], $score, $member)) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }

        if ($lo === $nb) {
            return [$nb - 1, count($blocks[$nb - 1]['c'])];
        }

        $block = $blocks[$lo];
        $a = 0;
        $b = count($block['c']);

        while ($a < $b) {
            $mid = ($a + $b) >> 1;

            if (self::before($block['c'][$mid], $block['o'][$mid], $score, $member)) {
                $a = $mid + 1;
            } else {
                $b = $mid;
            }
        }

        return [$lo, $a];
    }

    /** Число элементов в блоках до блока $bi. */
    private function before_count(array $blocks, int $bi): int
    {
        $n = 0;

        for ($i = 0; $i < $bi; $i++) {
            $n += count($blocks[$i]['c']);
        }

        return $n;
    }

    /** Первый индекс (сквозной) с счётом >= score (inclusive) или > score. */
    private function edge(array $item, float $score, bool $inclusive): int
    {
        $blocks = $item['b'];
        $nb = count($blocks);
        $lo = 0;
        $hi = $nb;

        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            $last = $blocks[$mid]['c'][count($blocks[$mid]['c']) - 1];

            if ($inclusive ? $last < $score : $last <= $score) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }

        if ($lo === $nb) {
            return count($item['v']);
        }

        $c = $blocks[$lo]['c'];
        $a = 0;
        $b = count($c);

        while ($a < $b) {
            $mid = ($a + $b) >> 1;

            if ($inclusive ? $c[$mid] < $score : $c[$mid] <= $score) {
                $a = $mid + 1;
            } else {
                $b = $mid;
            }
        }

        return $this->before_count($blocks, $lo) + $a;
    }

    /** Место элемента (сквозной индекс). */
    private function lower(array $item, float $score, string $member): int
    {
        [$bi, $pos] = $this->locate($item['b'], $score, $member);

        return $this->before_count($item['b'], $bi) + $pos;
    }

    /** @return array{0: int, 1: int} индексы первого и последнего элемента в диапазоне счётов (from > to — пусто) */
    private function between(array $item, string $min, string $max): array
    {
        $minExclusive = str_starts_with($min, '(');
        $maxExclusive = str_starts_with($max, '(');
        $lo = self::score($minExclusive ? substr($min, 1) : $min);
        $hi = self::score($maxExclusive ? substr($max, 1) : $max);

        return [$this->edge($item, $lo, !$minExclusive), $this->edge($item, $hi, $maxExclusive) - 1];
    }

    private function zinsert(array &$item, string $member, float $score): void
    {
        if ($item['b'] === []) {
            $item['b'][] = ['o' => [$member], 'c' => [$score]];
            $item['v'][$member] = $score;

            return;
        }

        [$bi, $pos] = $this->locate($item['b'], $score, $member);
        $block = &$item['b'][$bi];
        array_splice($block['o'], $pos, 0, [$member]);
        array_splice($block['c'], $pos, 0, [$score]);

        if (count($block['c']) > self::BLOCK * 2) {
            $half = self::BLOCK;
            $tail = ['o' => array_splice($block['o'], $half), 'c' => array_splice($block['c'], $half)];
            unset($block);
            array_splice($item['b'], $bi + 1, 0, [$tail]);
        }

        $item['v'][$member] = $score;
    }

    private function zremove(array &$item, string $member): void
    {
        [$bi, $pos] = $this->locate($item['b'], $item['v'][$member], $member);
        array_splice($item['b'][$bi]['o'], $pos, 1);
        array_splice($item['b'][$bi]['c'], $pos, 1);

        if ($item['b'][$bi]['c'] === []) {
            array_splice($item['b'], $bi, 1);
        }

        unset($item['v'][$member]);
    }

    /** @return list<array{0: string, 1: float}> */
    private function slice(array $item, int $from, int $length, bool $reverse): array
    {
        $out = [];
        $skip = $from;
        $need = $length;

        foreach ($item['b'] as $block) {
            $size = count($block['c']);

            if ($skip >= $size) {
                $skip -= $size;

                continue;
            }

            $take = min($need, $size - $skip);

            foreach (array_slice($block['o'], $skip, $take) as $i => $member) {
                $out[] = [(string) $member, $block['c'][$skip + $i]];
            }

            $need -= $take;
            $skip = 0;

            if ($need <= 0) {
                break;
            }
        }

        return $reverse ? array_reverse($out) : $out;
    }

    private function cut(string $key, int $from, int $to): int
    {
        if ($from > $to) {
            return 0;
        }

        foreach ($this->slice($this->items[$key], $from, $to - $from + 1, false) as [$member]) {
            $this->zremove($this->items[$key], $member);
        }

        $this->settle($key);

        return $to - $from + 1;
    }

    private function reindex(string $key): void
    {
        $scores = $this->items[$key]['v'];
        $members = array_map('strval', array_keys($scores));
        $values = array_values($scores);
        array_multisort($values, SORT_ASC, SORT_NUMERIC, $members, SORT_ASC, SORT_STRING);

        $blocks = [];

        foreach (array_chunk($members, self::BLOCK) as $i => $chunk) {
            $blocks[] = ['o' => $chunk, 'c' => array_map('floatval', array_slice($values, $i * self::BLOCK, self::BLOCK))];
        }

        $this->items[$key]['b'] = $blocks;
    }
}
