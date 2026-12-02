<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Config;

use InvalidArgumentException;
use Neo\Information\Memory\Transport\HttpTransport;
use Neo\Information\Memory\Transport\TcpTransport;
use Neo\Information\Memory\Transport\TransportContract;
use Neo\Information\Memory\Transport\UnixSocketTransport;

/**
 * Настройки Memory (секция `memory` в app/Config/Cache.php) с значениями по умолчанию.
 * Один объект на клиента, демона и консольные команды: пути и транспорт вычисляются в одном месте.
 */
final class MemorySettings
{
    /** Длина sun_path у Unix-сокета ограничена (108 байт), с запасом. */
    private const int SOCKET_PATH_LIMIT = 100;

    /**
     * @param array<string, mixed> $config секция memory
     */
    public function __construct(
        private readonly array $config,
        private readonly string $basePath,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->config;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value ?? $default;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    // ── Движок ─────────────────────────────────────────────

    /** auto | shm | array */
    public function engine(): string
    {
        return strtolower((string) $this->get('engine', 'auto'));
    }

    /** Размер арены, байт (для shm — размер сегмента; для array — потолок объёма данных). */
    public function size(): int
    {
        return max(1_048_576, (int) $this->get('size', 128 * 1024 * 1024));
    }

    public function shmKey(): int
    {
        $key = $this->get('shm_key');

        return $key !== null && $key !== ''
            ? (int) $key
            : crc32('neo-memory:' . $this->basePath) & 0x7FFFFFFF;
    }

    public function buckets(): ?int
    {
        $buckets = $this->get('buckets');

        return $buckets === null || $buckets === '' ? null : max(64, (int) $buckets);
    }

    /** Максимальный размер одного значения, байт. */
    public function maxValue(): int
    {
        return max(1024, (int) $this->get('max_value', 16 * 1024 * 1024));
    }

    // ── Клиент ─────────────────────────────────────────────

    public function timeout(): float
    {
        return max(0.01, (float) $this->get('timeout', 1.0));
    }

    /** Cache-стор не роняет сайт, если демон лёг: чтение — промах, запись — false. */
    public function failSilently(): bool
    {
        return filter_var($this->get('fail_silently', true), FILTER_VALIDATE_BOOL);
    }

    /**
     * Читать из shm напрямую, минуя сокет (быстрее на порядок). Только для демона на этой же машине,
     * на не-x86 по умолчанию выключено: lock-free чтение опирается на порядок записи x86 (TSO).
     * `true` включает принудительно.
     */
    public function directRead(): bool
    {
        $value = $this->get('direct_read', 'auto');

        if ($value === 'auto') {
            return in_array(strtolower(php_uname('m')), ['x86_64', 'amd64', 'i386', 'i686'], true);
        }

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    // ── Транспорты ─────────────────────────────────────────

    /** Имя основного транспорта: unix | tcp. `auto` — unix, а в Windows tcp. */
    public function transportName(): string
    {
        $name = strtolower((string) $this->get('transport', 'auto'));

        if ($name === 'auto') {
            return PHP_OS_FAMILY === 'Windows' ? 'tcp' : 'unix';
        }

        if (!in_array($name, ['unix', 'tcp'], true)) {
            throw new InvalidArgumentException("memory.transport: допустимо auto, unix или tcp, получено «{$name}».");
        }

        return $name;
    }

    /** Основной транспорт: через него ходят клиенты `Memory::` и `Cache::`. */
    public function transport(?string $name = null): TransportContract
    {
        $name ??= $this->transportName();

        return match ($name) {
            'unix' => new UnixSocketTransport($this->socketPath()),
            'tcp' => new TcpTransport(
                (string) $this->get('transports.tcp.host', '127.0.0.1'),
                (int) $this->get('transports.tcp.port', 9510),
                (string) $this->get('transports.tcp.token', ''),
                (array) $this->get('transports.tcp.tls', []),
            ),
            default => throw new InvalidArgumentException("Неизвестный транспорт Memory: «{$name}»."),
        };
    }

    /**
     * Узлы распределённого кластера: клиент делит ключи между ними консистентным хешированием.
     * Элемент: строка «host:port» (токен и TLS берутся из transports.tcp) или массив
     * ['transport' => 'tcp'|'unix', 'host', 'port', 'token', 'tls' => [...], 'path', 'weight'].
     * Пусто — единственный узел из `transport`.
     *
     * @return list<array{0: TransportContract, 1: int}> пары «транспорт, вес»
     */
    public function nodes(): array
    {
        $raw = $this->get('nodes', []);
        $raw = is_string($raw) ? array_filter(array_map('trim', explode(',', $raw))) : (array) $raw;

        if ($raw === []) {
            return [[$this->transport(), 1]];
        }

        $nodes = [];

        foreach ($raw as $spec) {
            if (is_string($spec)) {
                $spec = str_contains($spec, '/') ? ['transport' => 'unix', 'path' => $spec] : ['transport' => 'tcp', 'address' => $spec];
            }

            if (!is_array($spec)) {
                throw new InvalidArgumentException('memory.nodes: элемент должен быть строкой «host:port» или массивом.');
            }

            if (($spec['transport'] ?? 'tcp') === 'unix') {
                $nodes[] = [new UnixSocketTransport((string) ($spec['path'] ?? $this->socketPath())), max(1, (int) ($spec['weight'] ?? 1))];

                continue;
            }

            $host = (string) ($spec['host'] ?? $this->get('transports.tcp.host', '127.0.0.1'));
            $port = (int) ($spec['port'] ?? $this->get('transports.tcp.port', 9510));

            if (isset($spec['address'])) {
                $address = (string) $spec['address'];
                $cut = strrpos($address, ':');

                if ($cut !== false) {
                    $host = trim(substr($address, 0, $cut), '[]');
                    $port = (int) substr($address, $cut + 1);
                }
            }

            $nodes[] = [new TcpTransport(
                $host,
                $port,
                (string) ($spec['token'] ?? $this->get('transports.tcp.token', '')),
                (array) ($spec['tls'] ?? $this->get('transports.tcp.tls', [])),
            ), max(1, (int) ($spec['weight'] ?? 1))];
        }

        return $nodes;
    }

    /** Административный HTTP API (выключен по умолчанию). */
    public function httpEnabled(): bool
    {
        return filter_var($this->get('transports.http.enabled', false), FILTER_VALIDATE_BOOL);
    }

    public function http(): HttpTransport
    {
        return new HttpTransport(
            (string) $this->get('transports.http.host', '127.0.0.1'),
            (int) $this->get('transports.http.port', 9511),
            (string) $this->get('transports.http.token', ''),
        );
    }

    public function socketPath(): string
    {
        $path = $this->absolute((string) $this->get('transports.unix.path', 'app/Storage/Memory/memory.sock'));

        if (strlen($path) > self::SOCKET_PATH_LIMIT) {
            return rtrim(sys_get_temp_dir(), '/\\') . '/neo-memory-' . dechex(crc32($path)) . '.sock';
        }

        return $path;
    }

    // ── Снимки и очистка ───────────────────────────────────

    public function snapshotEnabled(): bool
    {
        return filter_var($this->get('snapshot.enabled', true), FILTER_VALIDATE_BOOL)
            && $this->snapshotInterval() > 0;
    }

    /** Период записи состояния в sqlite, секунды. 0 — снимков нет. */
    public function snapshotInterval(): int
    {
        return max(0, (int) $this->get('snapshot.interval', 60));
    }

    public function snapshotPath(): string
    {
        return $this->absolute((string) $this->get('snapshot.path', 'app/Storage/Memory/memory.sqlite'));
    }

    /** Поднять состояние из sqlite при старте демона (если арена пуста). */
    public function restore(): bool
    {
        return filter_var($this->get('snapshot.restore', true), FILTER_VALIDATE_BOOL);
    }

    public function logEnabled(): bool
    {
        return filter_var($this->get('snapshot.log', true), FILTER_VALIDATE_BOOL);
    }

    /** Сколько дней хранить записи в sqlite. 0 — не чистить. */
    public function retentionDays(): int
    {
        return max(0, (int) $this->get('cleanup.retention_days', 7));
    }

    /** Как часто демон сам чистит sqlite (секунды). 0 — только по cron (`php cli memory:prune`). */
    public function cleanupInterval(): int
    {
        return max(0, (int) $this->get('cleanup.interval', 3600));
    }

    /** Как часто демон выметает просроченные ключи из арены (секунды). 0 — только лениво при чтении. */
    public function sweepInterval(): int
    {
        return max(0, (int) $this->get('cleanup.sweep_interval', 30));
    }

    public function absolute(string $path): string
    {
        return preg_match('#^([a-zA-Z]:[\\\\/]|/)#', $path) === 1
            ? $path
            : rtrim($this->basePath, '/\\') . '/' . ltrim($path, '/\\');
    }
}
