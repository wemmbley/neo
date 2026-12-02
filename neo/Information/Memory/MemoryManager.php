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
use Neo\Information\Memory\Engine\SharedReader;
use Neo\Information\Memory\Transport\TcpTransport;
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
    use ManagesStructures;

    /** @var array<string, resource> */
    private static array $pool = [];

    /** @var array<string, float> */
    private static array $downUntil = [];

    private ?TransportContract $transport = null;

    /** @var list<TransportContract>|null */
    private ?array $nodes = null;

    /** Узел текущего обмена (клиент однопоточный, обмены не пересекаются). */
    private ?TransportContract $node = null;

    /** @var list<array{0: int, 1: int}>|null кольцо консистентного хеширования: [точка, номер узла] */
    private ?array $ring = null;

    private bool $sent = false;

    private SharedReader|false|null $direct = null;

    public function __construct(
        private readonly MemorySettings $settings,
        ?TransportContract $transport = null,
    ) {
        $this->transport = $transport;
    }

    /**
     * Прямой читатель shm: только если демон локальный (unix-сокет или loopback), прямое чтение включено
     * и поддержано. Для удалённого демона сегмент этой машины не имеет к нему отношения.
     */
    private function direct(): ?SharedReader
    {
        if ($this->direct === false) {
            return null;
        }

        if ($this->direct === null) {
            $transport = $this->nodes()[0];
            $local = !$this->isCluster() && ($transport->name() === 'unix'
                || ($transport instanceof TcpTransport && $transport->isLoopback() && $transport->token() === ''));

            $this->direct = $local && $this->settings->directRead() && $this->settings->engine() !== 'array'
                ? (SharedReader::for($this->settings->shmKey()) ?? false)
                : false;
        }

        return $this->direct ?: null;
    }

    public function settings(): MemorySettings
    {
        return $this->settings;
    }

    public function transport(): TransportContract
    {
        return $this->node ?? $this->nodes()[0];
    }

    /**
     * Узлы кластера. Без `memory.nodes` это один узел из `transport`; ключи делятся между узлами консистентным
     * хешированием (добавление узла переносит ~1/N ключей, для кэша это просто промах).
     *
     * @return list<TransportContract>
     */
    public function nodes(): array
    {
        if ($this->nodes === null) {
            if ($this->transport !== null) {
                $this->nodes = [$this->transport];
            } else {
                $pairs = $this->settings->nodes();
                $this->nodes = array_map(static fn (array $pair): TransportContract => $pair[0], $pairs);

                if (count($pairs) > 1) {
                    $this->ring = [];

                    foreach ($pairs as $index => [$transport, $weight]) {
                        for ($v = 0, $points = 128 * $weight; $v < $points; $v++) {
                            $this->ring[] = [crc32($transport->describe() . '#' . $v), $index];
                        }
                    }

                    usort($this->ring, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
                }
            }
        }

        return $this->nodes;
    }

    public function isCluster(): bool
    {
        return count($this->nodes()) > 1;
    }

    /**
     * Узел для ключа. «Тег» в фигурных скобках ({user:7}:profile) делит узел между ключами с одинаковым тегом:
     * так связанные ключи и множественные операции остаются на одном узле.
     */
    public function nodeFor(string $key): TransportContract
    {
        $nodes = $this->nodes();

        if ($this->ring === null) {
            return $nodes[0];
        }

        if (($open = strpos($key, '{')) !== false && ($close = strpos($key, '}', $open + 2)) !== false) {
            $key = substr($key, $open + 1, $close - $open - 1);
        }

        $point = crc32($key);
        $lo = 0;
        $hi = count($this->ring);

        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;

            if ($this->ring[$mid][0] < $point) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }

        return $nodes[$this->ring[$lo % count($this->ring)][1]];
    }

    /**
     * Разложить ключи по узлам: [номер узла => [исходный индекс => ключ]].
     *
     * @param list<string> $keys
     * @return array<int, array<int, string>>
     */
    private function group(array $keys): array
    {
        $nodes = $this->nodes();
        $groups = [];

        foreach ($keys as $i => $key) {
            $node = $this->nodeFor((string) $key);
            $groups[array_search($node, $nodes, true)][$i] = $key;
        }

        return $groups;
    }

    /** Один узел для набора ключей или ошибка: операция над несколькими ключами не работает между узлами. */
    private function sameNode(array $keys): TransportContract
    {
        $node = null;

        foreach ($keys as $key) {
            $current = $this->nodeFor((string) $key);

            if ($node !== null && $current !== $node) {
                throw new MemoryException('Memory: ключи [' . implode(', ', array_map('strval', $keys)) . '] попадают на разные узлы кластера; свяжите их тегом {…}.');
            }

            $node = $current;
        }

        return $node ?? $this->nodes()[0];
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
        $direct = $this->direct();

        if ($direct !== null) {
            $hit = $direct->get($key);

            if ($hit !== false) {
                return $hit[0] ?? null;
            }
        }

        [$status, $fields] = $this->call(Op::GET, [$key], $key);

        return $status === Frame::OK ? ($fields[0] ?? null) : null;
    }

    public function has(string $key): bool
    {
        $direct = $this->direct();

        # Прямое чтение видит только строки в shm: «нет» не значит, что нет структуры, поэтому промах уточняет демон.
        if ($direct !== null && ($hit = $direct->get($key)) !== false && $hit !== null) {
            return true;
        }

        return ($this->call(Op::HAS, [$key], $key)[1][0] ?? '0') === '1';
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
        $direct = $this->direct();

        if ($direct !== null) {
            $fields = [];

            foreach ($keys as $i => $key) {
                $hit = $direct->get($key);

                if ($hit === false) {
                    $fields = null;

                    break;
                }

                $fields[$i] = $hit[0] ?? null;
            }
        }

        if (!isset($fields)) {
            $fields = [];

            foreach ($this->group($keys) as $index => $part) {
                $values = $this->call(Op::MGET, array_values($part), $this->nodes()[$index])[1];
                $n = 0;

                foreach ($part as $i => $key) {
                    $fields[$i] = $values[$n++] ?? null;
                }
            }
        }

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
        [$status, $fields] = $this->call(Op::TTL, [$key], $key);

        return $status === Frame::OK ? (int) $fields[0] : null;
    }

    /** @return list<string> */
    public function keys(string $prefix = '', int $limit = 0): array
    {
        $keys = [];

        foreach ($this->nodes() as $node) {
            $keys = array_merge($keys, array_map('strval', $this->call(Op::KEYS, [$prefix, $limit], $node)[1]));

            if ($limit > 0 && count($keys) >= $limit) {
                return array_slice($keys, 0, $limit);
            }
        }

        return $keys;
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
        return $this->call(Op::SET, [$key, Codec::encode($value), $expiresAt], $key)[0] === Frame::OK;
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

        $ok = true;

        foreach ($this->group(array_map('strval', array_keys($values))) as $index => $part) {
            $fields = [$expires];

            foreach ($part as $key) {
                $fields[] = (string) $key;
                $fields[] = Codec::encode($values[$key]);
            }

            $ok = $this->call(Op::MSET, $fields, $this->nodes()[$index])[0] === Frame::OK && $ok;
        }

        return $ok;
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
        return $this->call(Op::ADD, [$key, Codec::encode($value), $expiresAt], $key)[0] === Frame::OK;
    }

    /**
     * Атомарно прибавить к числу (создаёт ключ, если его нет; срок жизни сохраняется).
     * false — в ключе не число.
     */
    public function increment(string $key, int|float $by = 1): int|float|false
    {
        [$status, $fields] = $this->call(Op::INCR, [$key, Codec::encode($by)], $key);

        return $status === Frame::OK ? Codec::decode($fields[0]) : false;
    }

    public function decrement(string $key, int|float $by = 1): int|float|false
    {
        return $this->increment($key, -$by);
    }

    /** Новый срок жизни существующему ключу. */
    public function expire(string $key, DateTimeInterface|DateInterval|int $ttl): bool
    {
        return $this->call(Op::EXPIRE, [$key, $this->expiresAt($ttl)], $key)[0] === Frame::OK;
    }

    /**
     * Пакет записей одним кругом по сокету (см. {@see Pipeline}). Возвращает результаты по порядку команд.
     * Обрыв связи посреди пакета бросает исключение: какая часть команд выполнена, неизвестно.
     *
     * @param Closure(Pipeline): mixed $build
     * @return list<mixed>
     */
    public function pipeline(Closure $build): array
    {
        $pipeline = new Pipeline(fn (DateTimeInterface|DateInterval|int|null $ttl): int => $this->expiresAt($ttl));
        $build($pipeline);

        $commands = $pipeline->commands();
        $results = [];
        $error = null;
        $limit = $this->settings->maxValue() + 65536;
        $nodes = $this->nodes();
        $plan = [];

        foreach ($commands as $i => $command) {
            $plan[array_search($this->nodeFor((string) ($command[3] ?? $command[1][0] ?? '')), $nodes, true)][] = $i;
        }

        foreach ($plan as $nodeIndex => $indices) {
            $node = $nodes[$nodeIndex];
            $this->node = $node;

            for ($p = 0, $total = count($indices); $p < $total;) {
                $frames = [];
                $bytes = 0;

                while ($p < $total && count($frames) < 256 && $bytes < 524288) {
                    $index = $indices[$p];
                    $frame = Frame::encode($commands[$index][0], $commands[$index][1]);

                    if (strlen($frame) > $limit) {
                        throw new MemoryFullException('запрос ' . strlen($frame) . ' байт больше лимита memory.max_value (' . $this->settings->maxValue() . ').');
                    }

                    $frames[$index] = $frame;
                    $bytes += strlen($frame);
                    $p++;
                }

                try {
                    $fresh = false;
                    $stream = $this->stream($fresh);
                    $this->write($stream, implode('', $frames));

                    foreach (array_keys($frames) as $index) {
                        $response = $this->receive($stream);
                        $status = ord($response[0]);
                        $fields = Frame::fields($response);

                        if ($status === Frame::ERROR) {
                            $message = (string) ($fields[0] ?? 'неизвестная ошибка');
                            $error ??= str_starts_with($message, 'full: ')
                                ? new MemoryFullException(substr($message, 6))
                                : new MemoryException('Memory: ' . $message);
                            $results[$index] = false;

                            continue;
                        }

                        $results[$index] = Pipeline::result($commands[$index][2], $status, $fields);
                    }
                } catch (MemoryConnectionException $e) {
                    $this->drop($node);

                    throw $e;
                }
            }
        }

        ksort($results);

        if ($error !== null) {
            throw $error;
        }

        return array_values($results);
    }

    // ── Удаление ───────────────────────────────────────────

    /** Удалить ключи, вернуть сколько реально удалено. */
    public function delete(string ...$keys): int
    {
        $count = 0;

        foreach ($this->group(array_values($keys)) as $index => $part) {
            $count += (int) ($this->call(Op::DEL, array_values($part), $this->nodes()[$index])[1][0] ?? 0);
        }

        return $count;
    }

    public function forget(string ...$keys): int
    {
        return $this->delete(...$keys);
    }

    /** Удалить все ключи с префиксом ('' — вообще всё). */
    public function flushPrefix(string $prefix): int
    {
        $count = 0;

        foreach ($this->nodes() as $node) {
            $count += (int) ($this->call(Op::DELPFX, [$prefix], $node)[1][0] ?? 0);
        }

        return $count;
    }

    public function flush(): void
    {
        foreach ($this->nodes() as $node) {
            $this->call(Op::FLUSH, [], $node);
        }
    }

    // ── Служебное ──────────────────────────────────────────

    public function ping(): bool
    {
        try {
            foreach ($this->nodes() as $node) {
                if (($this->call(Op::PING, [], $node)[1][0] ?? null) !== 'PONG') {
                    return false;
                }
            }

            return true;
        } catch (MemoryException) {
            return false;
        }
    }

    /** Выместить просроченные ключи сейчас. */
    public function prune(): int
    {
        $count = 0;

        foreach ($this->nodes() as $node) {
            $count += (int) ($this->call(Op::PRUNE, [], $node)[1][0] ?? 0);
        }

        return $count;
    }

    /** Записать снимок в sqlite сейчас. */
    public function save(): string
    {
        return $this->everywhere(Op::SAVE);
    }

    /** Чистка sqlite и арены сейчас (то же, что делает демон по таймеру). */
    public function cleanup(): string
    {
        return $this->everywhere(Op::CLEANUP);
    }

    /** @return array<string, mixed> */
    public function stats(): array
    {
        if (!$this->isCluster()) {
            return json_decode((string) ($this->call(Op::STATS)[1][0] ?? '{}'), true) ?: [];
        }

        $stats = ['cluster' => true, 'nodes' => []];

        foreach ($this->nodes() as $node) {
            try {
                $stats['nodes'][$node->describe()] = json_decode((string) ($this->call(Op::STATS, [], $node)[1][0] ?? '{}'), true) ?: [];
            } catch (MemoryConnectionException $e) {
                $stats['nodes'][$node->describe()] = ['error' => $e->getMessage()];
            }
        }

        return $stats;
    }

    /** Закрыть соединение этого процесса (в Swoole/CLI-скриптах после работы). */
    public function disconnect(): void
    {
        foreach ($this->nodes() as $node) {
            $this->drop($node);
        }
    }

    /** Команда на каждом узле; ответы склеиваются (для одного узла это его ответ). */
    private function everywhere(int $op): string
    {
        $out = [];

        foreach ($this->nodes() as $node) {
            $message = (string) ($this->call($op, [], $node)[1][0] ?? '');
            $out[] = $this->isCluster() ? $node->describe() . ': ' . $message : $message;
        }

        return implode('; ', $out);
    }

    // ── Обмен с демоном ────────────────────────────────────

    /**
     * @param list<string|int|null> $fields
     * @return array{0: int, 1: list<string|null>}
     *
     * @throws MemoryException
     */
    private function call(int $op, array $fields = [], TransportContract|string|null $route = null): array
    {
        $this->node = match (true) {
            $route instanceof TransportContract => $route,
            is_string($route) => $this->nodeFor($route),
            default => $this->nodes()[0],
        };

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
        $name = $this->poolKey($transport);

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
        $this->write($stream, $frame);
        $this->sent = true;

        return $this->receive($stream);
    }

    /**
     * @param resource $stream
     *
     * @throws MemoryConnectionException
     */
    private function write($stream, string $frame): void
    {
        $length = strlen($frame);
        $offset = 0;

        while ($offset < $length) {
            $written = @fwrite($stream, $offset === 0 ? $frame : substr($frame, $offset));

            if ($written === false || $written === 0) {
                throw new MemoryConnectionException('Memory: не удалось отправить запрос демону.');
            }

            $offset += $written;
        }
    }

    /**
     * @param resource $stream
     *
     * @throws MemoryConnectionException
     */
    private function receive($stream): string
    {
        $size = unpack('N', $this->readExact($stream, 4))[1];

        return $size === 0 ? throw new MemoryConnectionException('Memory: пустой ответ демона.') : $this->readExact($stream, $size);
    }

    /**
     * @param resource $stream
     */
    private function readExact($stream, int $bytes): string
    {
        $data = '';
        $deadline = microtime(true) + $this->settings->timeout();

        while (strlen($data) < $bytes) {
            $chunk = @fread($stream, $bytes - strlen($data));

            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($stream);

                # TLS-поток может вернуть пустоту, пока неполная запись не дошла целиком: это ещё не обрыв.
                if (!$meta['eof'] && !($meta['timed_out'] ?? false) && microtime(true) < $deadline) {
                    usleep(50);

                    continue;
                }

                throw new MemoryConnectionException($meta['timed_out'] ?? false
                    ? 'Memory: демон не ответил за ' . $this->settings->timeout() . ' с.'
                    : 'Memory: демон оборвал соединение.');
            }

            $data .= $chunk;
        }

        return $data;
    }

    private function drop(?TransportContract $transport = null): void
    {
        $name = $this->poolKey($transport ?? $this->transport());

        if (isset(self::$pool[$name])) {
            @fclose(self::$pool[$name]);
            unset(self::$pool[$name]);
        }
    }

    /** Соединение принадлежит паре «адрес + токен»: другой токен не должен подхватить чужую аутентификацию. */
    private function poolKey(TransportContract $transport): string
    {
        $tls = $transport instanceof TcpTransport ? '#' . crc32(serialize($transport->tlsOptions())) : '';

        return $transport->describe() . '#' . crc32($transport->token()) . $tls;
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
