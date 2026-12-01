<?php

declare(strict_types=1);

namespace Neo\Information\Cache\Stores;

use Neo\Information\Cache\Contracts\PrefixFlushableContract;
use Neo\Information\Cache\Contracts\RamStoreContract;
use Neo\Information\Cache\Exceptions\CacheException;
use Neo\Information\Memory\Codec;
use Redis;
use RedisException;
use Throwable;

/**
 * Cache в Redis (расширение ext-redis). Включается так: CACHE_STORE=redis,
 * параметры подключения — в app/Config/Cache.php, секция `redis`.
 *
 * Формат значений такой же, как у демона Memory ({@see Codec}); срок жизни хранит Redis (EX).
 * Increment атомарен (Lua) и сохраняет TTL (нужен Redis 6.0+ ради KEEPTTL).
 * Числа в Lua — double: целые точны до 2^53.
 *
 * Если Redis недоступен и fail_silently=true (по умолчанию), чтение — промах, запись — false.
 */
class RedisStore extends BasicStore implements RamStoreContract, PrefixFlushableContract
{
    private const string INCREMENT = <<<'LUA'
        local v = redis.call('GET', KEYS[1])
        if not v then
            redis.call('SET', KEYS[1], ARGV[1])
            return ARGV[1]
        end
        local a, b = string.sub(v, 1, 1), string.sub(ARGV[1], 1, 1)
        if a ~= 'i' and a ~= 'd' then
            return false
        end
        local r = tonumber(string.sub(v, 2)) + tonumber(string.sub(ARGV[1], 2))
        local out
        if a == 'i' and b == 'i' then
            out = 'i' .. string.format('%d', r)
        else
            out = 'd' .. string.format('%.17g', r)
        end
        redis.call('SET', KEYS[1], out, 'KEEPTTL')
        return out
        LUA;

    private ?Redis $client = null;

    /**
     * @param array<string, mixed> $config секция redis из app/Config/Cache.php
     */
    public function __construct(
        private readonly array $config = [],
        string $prefix = '',
        private readonly bool $failSilently = true,
        ?Redis $client = null,
    ) {
        parent::__construct($prefix);
        $this->client = $client;
    }

    protected function prefixed(string $key): string
    {
        return $this->prefix === '' ? $key : $this->prefix . ':' . $key;
    }

    protected function fetch(string $key): ?array
    {
        return $this->guard(function () use ($key): ?array {
            $raw = $this->redis()->get($this->prefixed($key));

            return is_string($raw) ? ['value' => Codec::decode($raw), 'expires' => null] : null;
        }, null);
    }

    protected function write(string $key, mixed $value, ?int $expiresAt): bool
    {
        return $this->guard(function () use ($key, $value, $expiresAt): bool {
            $raw = Codec::encode($value);
            $name = $this->prefixed($key);

            if ($expiresAt === null) {
                return $this->redis()->set($name, $raw) === true;
            }

            return $this->redis()->setex($name, max(1, $expiresAt - $this->now()), $raw) === true;
        }, false);
    }

    protected function writeIfAbsent(string $key, mixed $value, ?int $expiresAt): bool
    {
        return $this->guard(function () use ($key, $value, $expiresAt): bool {
            $options = $expiresAt === null ? ['nx'] : ['nx', 'ex' => max(1, $expiresAt - $this->now())];

            return $this->redis()->set($this->prefixed($key), Codec::encode($value), $options) === true;
        }, false);
    }

    protected function remove(string $key): bool
    {
        return $this->guard(function () use ($key): bool {
            $this->redis()->unlink($this->prefixed($key));

            return true;
        }, false);
    }

    public function flush(): bool
    {
        return $this->guard(function (): bool {
            if ($this->prefix === '') {
                return $this->redis()->flushDB() === true;
            }

            $this->deleteByPattern($this->prefix . ':');

            return true;
        }, false);
    }

    public function flushPrefix(string $prefix): int
    {
        return $this->guard(fn (): int => $this->deleteByPattern($this->prefixed($prefix)), 0);
    }

    public function many(array $keys): array
    {
        $keys = array_values(array_map('strval', $keys));

        if ($keys === []) {
            return [];
        }

        foreach ($keys as $key) {
            $this->assertKey($key);
        }

        $values = $this->guard(fn (): array => $this->redis()->mget(array_map($this->prefixed(...), $keys)), []);
        $result = [];

        foreach ($keys as $i => $key) {
            $raw = $values[$i] ?? false;
            $result[$key] = is_string($raw) ? Codec::decode($raw) : null;
        }

        return $result;
    }

    public function increment(string $key, int|float $value = 1): int|float|false
    {
        $this->assertKey($key);

        return $this->guard(function () use ($key, $value): int|float|false {
            $result = $this->redis()->eval(self::INCREMENT, [$this->prefixed($key), Codec::encode($value)], 1);

            return is_string($result) ? Codec::decode($result) : false;
        }, false);
    }

    public function client(): Redis
    {
        return $this->redis();
    }

    // ── Внутренности ───────────────────────────────────────

    private function deleteByPattern(string $prefix): int
    {
        $redis = $this->redis();
        $pattern = addcslashes($prefix, '*?[]\\') . '*';
        $iterator = null;
        $removed = 0;

        do {
            $keys = $redis->scan($iterator, $pattern, 1000);

            if (is_array($keys) && $keys !== []) {
                $removed += (int) $redis->unlink($keys);
            }
        } while ($iterator > 0);

        return $removed;
    }

    private function redis(): Redis
    {
        if ($this->client !== null) {
            return $this->client;
        }

        if (!class_exists(Redis::class)) {
            throw new CacheException('Redis-стор требует расширение ext-redis.');
        }

        $c = $this->config;
        $redis = new Redis();
        $timeout = (float) ($c['timeout'] ?? 1.0);
        $persistent = filter_var($c['persistent'] ?? false, FILTER_VALIDATE_BOOL);
        $host = (string) ($c['path'] ?? '') !== ''
            ? (string) $c['path']
            : (($c['scheme'] ?? 'tcp') === 'tls' ? 'tls://' : '') . (string) ($c['host'] ?? '127.0.0.1');
        $port = (string) ($c['path'] ?? '') !== '' ? -1 : (int) ($c['port'] ?? 6379);

        try {
            $connected = $persistent
                ? $redis->pconnect($host, $port, $timeout, (string) ($c['persistent_id'] ?? 'neo'))
                : $redis->connect($host, $port, $timeout);

            if (!$connected) {
                throw new CacheException("Redis: не удалось подключиться к {$host}:{$port}.");
            }

            if (isset($c['read_timeout'])) {
                $redis->setOption(Redis::OPT_READ_TIMEOUT, (float) $c['read_timeout']);
            }

            $password = (string) ($c['password'] ?? '');

            if ($password !== '') {
                $username = (string) ($c['username'] ?? '');
                $redis->auth($username !== '' ? [$username, $password] : $password);
            }

            if (isset($c['database']) && (int) $c['database'] !== 0) {
                $redis->select((int) $c['database']);
            }
        } catch (RedisException $e) {
            throw new CacheException('Redis: ' . $e->getMessage(), 0, $e);
        }

        return $this->client = $redis;
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @param T $fallback
     * @return T
     */
    private function guard(callable $operation, mixed $fallback): mixed
    {
        try {
            return $operation();
        } catch (CacheException | RedisException $e) {
            $this->client = null;

            if (!$this->failSilently) {
                throw $e instanceof CacheException ? $e : new CacheException('Redis: ' . $e->getMessage(), 0, $e);
            }

            return $fallback;
        }
    }
}
