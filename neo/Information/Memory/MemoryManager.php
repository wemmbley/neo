<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Exceptions\MemoryFullException;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;
use Neo\Information\Memory\Transport\TransportContract;

/**
 * Клиент демона Memory (фасад `Memory::`).
 *
 *   Memory::put('myVar', 5);            // положить в ОЗУ (через демона)
 *   Memory::put('k', $rows, 300);       // со сроком жизни в секундах
 *   Memory::get('myVar');               // 5
 *   Memory::delete('myVar');            // удалить
 *
 * Значения: скаляры, массивы, объекты (serialize для сложных типов, см. {@see Codec}).
 * Соединение одно на процесс (для Unix-сокета постоянное: переживает запрос в FPM). Если соединение оборвалось
 * на переиспользуемом сокете, запрос один раз повторяется (повторяются только идемпотентные операции
 * либо те, что не успели уйти). Ошибки связи — {@see MemoryConnectionException}.
 */
class MemoryManager
{
    /** @var array<string, resource> */
    private static array $pool = [];

    /** @var array<string, float> */
    private static array $downUntil = [];

    private ?TransportContract $transport = null;

    private bool $sent = false;

    public function __construct(
        private readonly MemorySettings $settings,
        ?TransportContract $transport = null,
    ) {
        $this->transport = $transport;
    }

    public function settings(): MemorySettings
    {
        return $this->settings;
    }

    public function transport(): TransportContract
    {
        return $this->transport ??= $this->settings->transport();
    }

    // ── Чтение ─────────────────────────────────────────────

    public function get(string $key, mixed $default = null): mixed
    {
        $raw = $this->getRaw($key);

        if ($raw === null) {
            return $default instanceof Closure ? $default() : $default;
        }

        return Codec::decode($raw);
    }

    /** Закодированное значение или null, если ключа нет. */
    public function getRaw(string $key): ?string
    {
        [$status, $fields] = $this->call(Op::GET, [$key]);

        return $status === Frame::OK ? ($fields[0] ?? null) : null;
    }

    public function has(string $key): bool
    {
        return ($this->call(Op::HAS, [$key])[1][0] ?? '0') === '1';
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed> ключи без значения в результат не попадают
     */
    public function many(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $keys = array_values(array_map('strval', $keys));
        $fields = $this->call(Op::MGET, $keys)[1];
        $result = [];

        foreach ($keys as $i => $key) {
            if (($fields[$i] ?? null) !== null) {
                $result[$key] = Codec::decode($fields[$i]);
            }
        }

        return $result;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->delete($key);

        return $value;
    }

    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        $raw = $this->getRaw($key);

        if ($raw !== null) {
            return Codec::decode($raw);
        }

        $value = $callback();
        $this->put($key, $value, $ttl);

        return $value;
    }

    /**
     * Секунд до смерти ключа: -1 — навсегда, null — ключа нет.
     */
    public function ttl(string $key): ?int
    {
        [$status, $fields] = $this->call(Op::TTL, [$key]);

        return $status === Frame::OK ? (int) $fields[0] : null;
    }

    /** @return list<string> */
    public function keys(string $prefix = '', int $limit = 0): array
    {
        return array_map('strval', $this->call(Op::KEYS, [$prefix, $limit])[1]);
    }

    // ── Запись ─────────────────────────────────────────────

    /**
     * ttl <= 0 удаляет ключ. null — без срока жизни.
     */
    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        $expires = $this->expiresAt($ttl);

        if ($expires !== 0 && $expires <= time()) {
            $this->delete($key);

            return true;
        }

        return $this->putAt($key, $value, $expires);
    }

    /** Запись с абсолютным сроком (unix time, 0 — навсегда). */
    public function putAt(string $key, mixed $value, int $expiresAt = 0): bool
    {
        return $this->call(Op::SET, [$key, Codec::encode($value), $expiresAt])[0] === Frame::OK;
    }

    /** @param array<string, mixed> $values */
    public function putMany(array $values, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        $expires = $this->expiresAt($ttl);

        if ($values === []) {
            return true;
        }

        if ($expires !== 0 && $expires <= time()) {
            $this->delete(...array_map('strval', array_keys($values)));

            return true;
        }

        $fields = [$expires];

        foreach ($values as $key => $value) {
            $fields[] = (string) $key;
            $fields[] = Codec::encode($value);
        }

        return $this->call(Op::MSET, $fields)[0] === Frame::OK;
    }

    public function forever(string $key, mixed $value): bool
    {
        return $this->put($key, $value);
    }

    /** Записать, только если ключа нет (атомарно). */
    public function add(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        $expires = $this->expiresAt($ttl);

        return !($expires !== 0 && $expires <= time()) && $this->addAt($key, $value, $expires);
    }

    public function addAt(string $key, mixed $value, int $expiresAt = 0): bool
    {
        return $this->call(Op::ADD, [$key, Codec::encode($value), $expiresAt])[0] === Frame::OK;
    }

    /**
     * Атомарно прибавить к числу (создаёт ключ, если его нет; срок жизни сохраняется).
     * false — в ключе не число.
     */
    public function increment(string $key, int|float $by = 1): int|float|false
    {
        [$status, $fields] = $this->call(Op::INCR, [$key, Codec::encode($by)]);

        return $status === Frame::OK ? Codec::decode($fields[0]) : false;
    }

    public function decrement(string $key, int|float $by = 1): int|float|false
    {
        return $this->increment($key, -$by);
    }

    /** Новый срок жизни существующему ключу. */
    public function expire(string $key, DateTimeInterface|DateInterval|int $ttl): bool
    {
        return $this->call(Op::EXPIRE, [$key, $this->expiresAt($ttl)])[0] === Frame::OK;
    }

    // ── Удаление ───────────────────────────────────────────

    /** Удалить ключи, вернуть сколько реально удалено. */
    public function delete(string ...$keys): int
    {
        return $keys === [] ? 0 : (int) ($this->call(Op::DEL, $keys)[1][0] ?? 0);
    }

    public function forget(string ...$keys): int
    {
        return $this->delete(...$keys);
    }

    /** Удалить все ключи с префиксом ('' — вообще всё). */
    public function flushPrefix(string $prefix): int
    {
        return (int) ($this->call(Op::DELPFX, [$prefix])[1][0] ?? 0);
    }

    public function flush(): void
    {
        $this->call(Op::FLUSH);
    }

    // ── Служебное ──────────────────────────────────────────

    public function ping(): bool
    {
        try {
            return ($this->call(Op::PING)[1][0] ?? null) === 'PONG';
        } catch (MemoryException) {
            return false;
        }
    }

    /** Выместить просроченные ключи сейчас. */
    public function prune(): int
    {
        return (int) ($this->call(Op::PRUNE)[1][0] ?? 0);
    }

    /** Записать снимок в sqlite сейчас. */
    public function save(): string
    {
        return (string) ($this->call(Op::SAVE)[1][0] ?? '');
    }

    /** Чистка sqlite и арены сейчас (то же, что делает демон по таймеру). */
    public function cleanup(): string
    {
        return (string) ($this->call(Op::CLEANUP)[1][0] ?? '');
    }

    /** @return array<string, mixed> */
    public function stats(): array
    {
        return json_decode((string) ($this->call(Op::STATS)[1][0] ?? '{}'), true) ?: [];
    }

    /** Закрыть соединение этого процесса (в Swoole/CLI-скриптах после работы). */
    public function disconnect(): void
    {
        $this->drop();
    }

    // ── Обмен с демоном ────────────────────────────────────

    /**
     * @param list<string|int|null> $fields
     * @return array{0: int, 1: list<string|null>}
     *
     * @throws MemoryException
     */
    private function call(int $op, array $fields = []): array
    {
        $frame = Frame::encode($op, $fields);

        # Демон рвёт соединение на кадре больше лимита; клиент сообщает об этом понятной ошибкой заранее.
        if (strlen($frame) > $this->settings->maxValue() + 65536) {
            throw new MemoryFullException('запрос ' . strlen($frame) . ' байт больше лимита memory.max_value (' . $this->settings->maxValue() . ').');
        }

        $idempotent = in_array($op, Op::IDEMPOTENT, true);

        for ($attempt = 1;; $attempt++) {
            $fresh = false;

            try {
                $response = $this->exchange($this->stream($fresh), $frame);
            } catch (MemoryConnectionException $e) {
                $this->drop();

                if ($attempt >= 2 || $fresh || ($this->sent && !$idempotent)) {
                    throw $e;
                }

                continue;
            }

            $status = ord($response[0]);
            $payload = Frame::fields($response);

            if ($status === Frame::ERROR) {
                $message = (string) ($payload[0] ?? 'неизвестная ошибка');

                throw str_starts_with($message, 'full: ')
                    ? new MemoryFullException(substr($message, 6))
                    : new MemoryException('Memory: ' . $message);
            }

            return [$status, $payload];
        }
    }

    /**
     * @return resource
     */
    private function stream(bool &$fresh)
    {
        $transport = $this->transport();
        $name = $this->poolKey();

        if (isset(self::$pool[$name])) {
            return self::$pool[$name];
        }

        if ((self::$downUntil[$name] ?? 0.0) > microtime(true)) {
            throw new MemoryConnectionException("Memory: демон недоступен ({$name}), повторная попытка чуть позже.");
        }

        try {
            $stream = $transport->connect($this->settings->timeout());
        } catch (MemoryConnectionException $e) {
            self::$downUntil[$name] = microtime(true) + 0.5;

            throw $e;
        }

        $seconds = (int) $this->settings->timeout();
        stream_set_timeout($stream, $seconds, (int) (($this->settings->timeout() - $seconds) * 1_000_000));
        self::$pool[$name] = $stream;
        unset(self::$downUntil[$name]);

        # Unix-сокет постоянный: за «новым» потоком может стоять старое соединение, поэтому один повтор разрешён.
        $fresh = $transport->name() !== 'unix';

        if ($transport->token() !== '') {
            try {
                $response = $this->exchange($stream, Frame::encode(Op::AUTH, [$transport->token()]));
            } catch (MemoryConnectionException $e) {
                $this->drop();

                throw $e;
            }

            if (ord($response[0]) !== Frame::OK) {
                $this->drop();

                throw new MemoryConnectionException('Memory: демон отклонил токен (' . $name . ').');
            }
        }

        return $stream;
    }

    /**
     * @param resource $stream
     *
     * @throws MemoryConnectionException
     */
    private function exchange($stream, string $frame): string
    {
        $this->sent = false;
        $length = strlen($frame);
        $offset = 0;

        while ($offset < $length) {
            $written = @fwrite($stream, $offset === 0 ? $frame : substr($frame, $offset));

            if ($written === false || $written === 0) {
                throw new MemoryConnectionException('Memory: не удалось отправить запрос демону.');
            }

            $offset += $written;
        }

        $this->sent = true;
        $size = unpack('N', $this->readExact($stream, 4))[1];

        return $size === 0 ? throw new MemoryConnectionException('Memory: пустой ответ демона.') : $this->readExact($stream, $size);
    }

    /**
     * @param resource $stream
     */
    private function readExact($stream, int $bytes): string
    {
        $data = '';

        while (strlen($data) < $bytes) {
            $chunk = @fread($stream, $bytes - strlen($data));

            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($stream);

                throw new MemoryConnectionException($meta['timed_out'] ?? false
                    ? 'Memory: демон не ответил за ' . $this->settings->timeout() . ' с.'
                    : 'Memory: демон оборвал соединение.');
            }

            $data .= $chunk;
        }

        return $data;
    }

    private function drop(): void
    {
        $name = $this->poolKey();

        if (isset(self::$pool[$name])) {
            @fclose(self::$pool[$name]);
            unset(self::$pool[$name]);
        }
    }

    /** Соединение принадлежит паре «адрес + токен»: другой токен не должен подхватить чужую аутентификацию. */
    private function poolKey(): string
    {
        $transport = $this->transport();

        return $transport->describe() . '#' . crc32($transport->token());
    }

    private function expiresAt(DateTimeInterface|DateInterval|int|null $ttl): int
    {
        return match (true) {
            $ttl === null => 0,
            is_int($ttl) => $ttl === 0 ? time() : time() + $ttl,
            $ttl instanceof DateInterval => (new DateTimeImmutable('@' . time()))->add($ttl)->getTimestamp(),
            default => $ttl->getTimestamp(),
        };
    }
}
