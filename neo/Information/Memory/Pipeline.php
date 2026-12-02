<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

use Closure;
use DateInterval;
use DateTimeInterface;
use Neo\Information\Memory\Engine\Structures;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;

/**
 * Пакет записей: все команды уходят в сокет подряд, ответы читаются потом. Круг по сокету платится
 * один раз на пакет, а не на каждую запись: ~20k записей/с превращаются в ~200k.
 *
 *   Memory::pipeline(function (Pipeline $p) {
 *       $p->put('a', 1, 60)->put('b', [1, 2])->increment('hits')->delete('old');
 *   });                                     // → [true, true, 5, 1]
 *
 * Команды выполняются демоном строго по порядку. Читать внутри пакета нельзя (результата ещё нет):
 * чтения и так идут мимо сокета, из shm.
 */
final class Pipeline
{
    /** @var list<array{0: int, 1: list<string|int>, 2: string, 3?: string}> */
    private array $commands = [];

    /** @param Closure(DateTimeInterface|DateInterval|int|null): int $expires */
    public function __construct(private readonly Closure $expires) {}

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): self
    {
        $expires = ($this->expires)($ttl);

        if ($expires !== 0 && $expires <= time()) {
            # Срок уже прошёл: запись равна удалению, а результат put — true, как у Memory::put().
            $this->commands[] = [Op::DEL, [$key], 'true'];

            return $this;
        }

        return $this->putAt($key, $value, $expires);
    }

    public function putAt(string $key, mixed $value, int $expiresAt = 0): self
    {
        $this->commands[] = [Op::SET, [$key, Codec::encode($value), $expiresAt], 'ok'];

        return $this;
    }

    public function add(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): self
    {
        $this->commands[] = [Op::ADD, [$key, Codec::encode($value), ($this->expires)($ttl)], 'ok'];

        return $this;
    }

    public function delete(string ...$keys): self
    {
        $this->commands[] = [Op::DEL, array_values($keys), 'count'];

        return $this;
    }

    public function increment(string $key, int|float $by = 1): self
    {
        $this->commands[] = [Op::INCR, [$key, Codec::encode($by)], 'number'];

        return $this;
    }

    public function decrement(string $key, int|float $by = 1): self
    {
        return $this->increment($key, -$by);
    }

    public function expire(string $key, DateTimeInterface|DateInterval|int $ttl): self
    {
        $this->commands[] = [Op::EXPIRE, [$key, ($this->expires)($ttl)], 'ok'];

        return $this;
    }

    /** Поле хеша: hset('u', 'visits', 1) или массив полей. */
    public function hset(string $key, string|array $field, mixed $value = null): self
    {
        $fields = [$key];

        foreach (is_array($field) ? $field : [$field => $value] as $name => $item) {
            $fields[] = (string) $name;
            $fields[] = Codec::encode($item);
        }

        $this->commands[] = [Op::HSET, $fields, 'count'];

        return $this;
    }

    public function hincrby(string $key, string $field, int|float $by = 1): self
    {
        $this->commands[] = [Op::HINCRBY, [$key, $field, Codec::encode($by)], 'number'];

        return $this;
    }

    public function hdel(string $key, string ...$fields): self
    {
        $this->commands[] = [Op::HDEL, [$key, ...$fields], 'count'];

        return $this;
    }

    public function sadd(string $key, string ...$members): self
    {
        $this->commands[] = [Op::SADD, [$key, ...$members], 'count'];

        return $this;
    }

    public function srem(string $key, string ...$members): self
    {
        $this->commands[] = [Op::SREM, [$key, ...$members], 'count'];

        return $this;
    }

    /** @param string|array<string, int|float> $member */
    public function zadd(string $key, string|array $member, int|float|null $score = null): self
    {
        $fields = ['', $key];

        foreach (is_array($member) ? $member : [$member => $score ?? 0] as $name => $value) {
            $fields[] = Structures::format((float) $value);
            $fields[] = (string) $name;
        }

        $this->commands[] = [Op::ZADD, $fields, 'count', $key];

        return $this;
    }

    public function zincrby(string $key, string $member, int|float $by = 1): self
    {
        $this->commands[] = [Op::ZINCRBY, [$key, Structures::format((float) $by), $member], 'score'];

        return $this;
    }

    public function zrem(string $key, string ...$members): self
    {
        $this->commands[] = [Op::ZREM, [$key, ...$members], 'count'];

        return $this;
    }

    /** @return list<array{0: int, 1: list<string|int>, 2: string, 3?: string}> */
    public function commands(): array
    {
        return $this->commands;
    }

    /**
     * Результат команды из ответа демона.
     *
     * @param list<string|null> $fields
     */
    public static function result(string $kind, int $status, array $fields): mixed
    {
        return match ($kind) {
            'count' => (int) ($fields[0] ?? 0),
            'true' => true,
            'score' => Structures::score((string) ($fields[0] ?? '0')),
            'number' => $status === Frame::OK ? Codec::decode((string) $fields[0]) : false,
            default => $status === Frame::OK,
        };
    }
}
