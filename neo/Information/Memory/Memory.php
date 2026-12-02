<?php

namespace Neo\Information\Memory;

use Closure;
use DateInterval;
use DateTimeInterface;
use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;

/**
 * Хранилище в оперативной памяти через демона (`php cli serve:memory`).
 *
 * @method static mixed get(string $key, mixed $default = null)
 * @method static bool has(string $key)
 * @method static array many(array $keys)
 * @method static mixed pull(string $key, mixed $default = null)
 * @method static mixed remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback)
 * @method static int|null ttl(string $key)
 * @method static array keys(string $prefix = '', int $limit = 0)
 * @method static bool put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null)
 * @method static bool putMany(array $values, DateTimeInterface|DateInterval|int|null $ttl = null)
 * @method static bool forever(string $key, mixed $value)
 * @method static bool add(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null)
 * @method static int|float|false increment(string $key, int|float $by = 1)
 * @method static int|float|false decrement(string $key, int|float $by = 1)
 * @method static list<mixed> pipeline(Closure $build)
 * @method static int hset(string $key, string|array $field, mixed $value = null)
 * @method static mixed hget(string $key, string $field, mixed $default = null)
 * @method static array hgetall(string $key)
 * @method static int|float|false hincrby(string $key, string $field, int|float $by = 1)
 * @method static int sadd(string $key, string ...$members)
 * @method static array smembers(string $key)
 * @method static array sinter(string ...$keys)
 * @method static int zadd(string $key, string|array $member, int|float|null $score = null)
 * @method static float zincrby(string $key, string $member, int|float $by = 1)
 * @method static array zrevrange(string $key, int $start = 0, int $stop = -1, bool $withScores = false)
 * @method static int|float|null aggregate(string $key, string $function = 'sum')
 * @method static string type(string $key)
 * @method static array nodes()
 * @method static bool expire(string $key, DateTimeInterface|DateInterval|int $ttl)
 * @method static int delete(string ...$keys)
 * @method static int forget(string ...$keys)
 * @method static int flushPrefix(string $prefix)
 * @method static void flush()
 * @method static bool ping()
 * @method static int prune()
 * @method static string save()
 * @method static string cleanup()
 * @method static array stats()
 * @method static void disconnect()
 */
#[FacadeOf(MemoryManager::class)]
class Memory extends Facade {}
