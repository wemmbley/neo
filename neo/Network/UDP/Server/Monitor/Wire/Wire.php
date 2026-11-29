<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Wire;

use Throwable;

/**
 * Бинарный формат UDP-пакетов между приложением и демоном мониторинга.
 *
 * Формат плоский и фиксированный: кодирование на горячем пути приложения = несколько вызовов pack(),
 * без обхода схемы. Все числа little-endian. Версия пакета в заголовке; неизвестные версии и типы
 * демон молча отбрасывает. Мониторинг никогда не должен ронять запрос, поэтому декодер не бросает исключений.
 *
 *   заголовок: "NM" · версия u8 · тип u8
 *
 *   REQ   (1) один запрос (sync-рантайм): pid, статус, флаги, фазы в мкс, маршрут, запросы к БД
 *   BATCH (2) агрегат воркера за ~1 с (Swoole): гауги воркера, маршруты с гистограммами, запросы к БД
 *   SLOW  (3) детали медленного запроса (та же раскладка, что REQ; в агрегаты не входит)
 */
final class Wire
{
    public const string MAGIC = 'NM';

    public const int VERSION = 1;

    public const int TYPE_REQ = 1;

    public const int TYPE_BATCH = 2;

    public const int TYPE_SLOW = 3;

    public const int FLAG_SLOW = 1;

    public const int FLAG_ABORTED = 2;

    /** Верхние границы корзин гистограммы задержки, мкс; последняя корзина (16-я) ловит всё, что больше. */
    public const array BOUNDS_US = [
        250, 500, 1_000, 2_000, 4_000, 8_000, 16_000, 32_000, 64_000, 128_000, 256_000, 512_000, 1_000_000, 2_000_000, 5_000_000,
    ];

    public const int BUCKETS = 16;

    /** Потолок размера одного датаграммного пакета: с запасом под MTU loopback и буфер Windows. */
    public const int MAX_PACKET = 60_000;

    public const int MAX_TEXT = 1024;

    private const int U32 = 0xFFFFFFFF;

    public static function bucket(int $us): int
    {
        foreach (self::BOUNDS_US as $i => $bound) {
            if ($us < $bound) {
                return $i;
            }
        }

        return self::BUCKETS - 1;
    }

    /**
     * Оценка квантиля по гистограмме (мс). Внутри корзины значение интерполируется линейно,
     * результат не превышает наблюдавшийся максимум.
     *
     * @param array<int, int> $hist
     */
    public static function quantile(array $hist, float $q, int $maxUs): float
    {
        $total = array_sum($hist);

        if ($total <= 0) {
            return 0.0;
        }

        $target = $q * $total;
        $seen = 0;

        foreach ($hist as $i => $count) {
            if ($count <= 0) {
                continue;
            }

            if ($seen + $count >= $target) {
                $low = $i === 0 ? 0 : self::BOUNDS_US[$i - 1];
                $high = self::BOUNDS_US[$i] ?? max($maxUs, $low * 2);
                $value = $low + ($high - $low) * (($target - $seen) / $count);

                return min($value, $maxUs > 0 ? $maxUs : $value) / 1000;
            }

            $seen += $count;
        }

        return $maxUs / 1000;
    }

    // ------------------------------------------------------------------
    // Кодирование
    // ------------------------------------------------------------------

    /**
     * @param array<int, array{0: int, 1: int, 2: int, 3: string|null}> $queries hash => [число, сумма мкс, максимум мкс, текст|null]
     */
    public static function encodeRequest(
        int $type,
        int $pid,
        int $status,
        int $flags,
        int $queryCount,
        int $latencyUs,
        int $busyUs,
        int $dbUs,
        int $poolUs,
        int $viewUs,
        int $httpUs,
        int $cpuUs,
        string $route,
        array $queries,
    ): string {
        $route = substr($route, 0, 255);

        $out = pack('a2CC', self::MAGIC, self::VERSION, $type)
            . pack(
                'VvCvVVVVVVV',
                $pid,
                min($status, 0xFFFF),
                $flags,
                min($queryCount, 0xFFFF),
                min($latencyUs, self::U32),
                min($busyUs, self::U32),
                min($dbUs, self::U32),
                min($poolUs, self::U32),
                min($viewUs, self::U32),
                min($httpUs, self::U32),
                min($cpuUs, self::U32),
            )
            . chr(strlen($route)) . $route;

        $entries = array_slice($queries, 0, 16, true);
        $out .= chr(count($entries));

        foreach ($entries as $hash => [$count, $us, $max, $text]) {
            $text = $text === null ? '' : substr($text, 0, self::MAX_TEXT);
            $out .= pack('VvVVv', $hash, min($count, 0xFFFF), min($us, self::U32), min($max, self::U32), strlen($text)) . $text;
        }

        return $out;
    }

    /**
     * Один или несколько пакетов BATCH: маршруты не помещаются в одну датаграмму, поэтому режутся на части.
     * Гауги воркера и запросы к БД едут в первой части.
     *
     * @param array{lag_us: int, coroutines: int, mem: int, pool: array{0: int, 1: int, 2: int, 3: int, 4: int}, kind?: int} $gauges kind: 0 = корутины (Swoole), 1 = sync-процесс с циклом событий
     * @param array<string, array<string, mixed>> $routes
     * @param array<int, array{0: int, 1: int, 2: int, 3: string|null}> $queries hash => [число, сумма мкс, максимум мкс, текст|null]
     * @return list<string>
     */
    public static function encodeBatch(int $pid, int $windowMs, array $gauges, array $routes, array $queries): array
    {
        $queryBlock = '';
        $queryCount = 0;

        foreach ($queries as $hash => [$count, $us, $max, $text]) {
            $text = $text === null ? '' : substr($text, 0, self::MAX_TEXT);
            $queryBlock .= pack('VVPVv', $hash, min($count, self::U32), $us, min($max, self::U32), strlen($text)) . $text;

            if (++$queryCount >= 64) {
                break;
            }
        }

        $chunks = [];
        $current = '';
        $currentCount = 0;

        foreach ($routes as $name => $r) {
            $name = substr((string) $name, 0, 255);
            $entry = chr(strlen($name)) . $name
                . pack(
                    'VVVVVPVPVPPPPP',
                    $r['count'], $r['s2'], $r['s3'], $r['s4'], $r['s5'],
                    $r['lat'], min($r['lat_max'], self::U32), $r['busy'],
                    min($r['db_n'], self::U32), $r['db'], $r['pool'], $r['view'], $r['http'], $r['cpu'],
                )
                . pack('V16', ...$r['hist']);

            if ($currentCount > 0 && strlen($current) + strlen($entry) > self::MAX_PACKET - strlen($queryBlock) - 200) {
                $chunks[] = [$current, $currentCount];
                $current = '';
                $currentCount = 0;
            }

            $current .= $entry;
            $currentCount++;
        }

        $chunks[] = [$current, $currentCount];

        $packets = [];

        foreach ($chunks as $i => [$body, $count]) {
            $first = $i === 0;
            $head = pack('a2CC', self::MAGIC, self::VERSION, self::TYPE_BATCH)
                . pack(
                    'VVVVPvvvvvvvC',
                    $pid,
                    $windowMs,
                    $first ? min($gauges['lag_us'], self::U32) : 0,
                    $first ? min($gauges['coroutines'], self::U32) : 0,
                    $first ? $gauges['mem'] : 0,
                    ...($first ? $gauges['pool'] : [0, 0, 0, 0, 0]),
                    ...[$count, $first ? $queryCount : 0, (int) ($gauges['kind'] ?? 0)],
                );

            $packets[] = $head . $body . ($first ? $queryBlock : '');
        }

        return $packets;
    }

    // ------------------------------------------------------------------
    // Декодирование
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>|null null для мусора, чужой версии и обрезанных пакетов
     */
    public static function decode(string $packet): ?array
    {
        if (strlen($packet) < 4 || $packet[0] !== 'N' || $packet[1] !== 'M' || ord($packet[2]) !== self::VERSION) {
            return null;
        }

        $type = ord($packet[3]);

        try {
            return match ($type) {
                self::TYPE_REQ, self::TYPE_SLOW => self::decodeRequest($packet, $type),
                self::TYPE_BATCH => self::decodeBatch($packet),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed>|null */
    private static function decodeRequest(string $p, int $type): ?array
    {
        if (strlen($p) < 4 + 37 + 1) {
            return null;
        }

        $h = unpack('Vpid/vstatus/Cflags/vqn/Vlat/Vbusy/Vdb/Vpool/Vview/Vhttp/Vcpu', $p, 4);

        if ($h === false) {
            return null;
        }

        $o = 4 + 37;
        $routeLength = ord($p[$o++]);

        if ($o + $routeLength + 1 > strlen($p)) {
            return null;
        }

        $route = substr($p, $o, $routeLength);
        $o += $routeLength;
        $entries = ord($p[$o++]);
        $queries = [];

        for ($i = 0; $i < $entries; $i++) {
            if ($o + 16 > strlen($p)) {
                return null;
            }

            $q = unpack('Vhash/vcount/Vus/Vmax/vlen', $p, $o);
            $o += 16;

            if ($q === false || $o + $q['len'] > strlen($p)) {
                return null;
            }

            $queries[$q['hash']] = [$q['count'], $q['us'], $q['max'], $q['len'] > 0 ? substr($p, $o, $q['len']) : null];
            $o += $q['len'];
        }

        return [
            'type' => $type,
            'pid' => $h['pid'],
            'status' => $h['status'],
            'flags' => $h['flags'],
            'queries_total' => $h['qn'],
            'latency_us' => $h['lat'],
            'busy_us' => $h['busy'],
            'db_us' => $h['db'],
            'pool_us' => $h['pool'],
            'view_us' => $h['view'],
            'http_us' => $h['http'],
            'cpu_us' => $h['cpu'],
            'route' => $route,
            'queries' => $queries,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function decodeBatch(string $p): ?array
    {
        $length = strlen($p);

        if ($length < 4 + 39) {
            return null;
        }

        $h = unpack('Vpid/Vwindow/Vlag/Vco/Pmem/vpt/vpi/vpl/vpm/vpw/vnr/vnq/Ckind', $p, 4);

        if ($h === false) {
            return null;
        }

        $o = 4 + 39;
        $routes = [];

        for ($i = 0; $i < $h['nr']; $i++) {
            if ($o >= $length) {
                return null;
            }

            $nameLength = ord($p[$o++]);

            if ($o + $nameLength + 84 + 64 > $length) {
                return null;
            }

            $name = substr($p, $o, $nameLength);
            $o += $nameLength;

            $r = unpack('Vcount/Vs2/Vs3/Vs4/Vs5/Plat/Vlat_max/Pbusy/Vdb_n/Pdb/Ppool/Pview/Phttp/Pcpu', $p, $o);
            $o += 84;
            $hist = unpack('V16', $p, $o);
            $o += 64;

            if ($r === false || $hist === false) {
                return null;
            }

            $r['hist'] = array_values($hist);
            $routes[$name] = $r;
        }

        $queries = [];

        for ($i = 0; $i < $h['nq']; $i++) {
            if ($o + 22 > $length) {
                return null;
            }

            $q = unpack('Vhash/Vcount/Pus/Vmax/vlen', $p, $o);
            $o += 22;

            if ($q === false || $o + $q['len'] > $length) {
                return null;
            }

            $queries[$q['hash']] = [$q['count'], $q['us'], $q['max'], $q['len'] > 0 ? substr($p, $o, $q['len']) : null];
            $o += $q['len'];
        }

        return [
            'type' => self::TYPE_BATCH,
            'pid' => $h['pid'],
            'window_ms' => $h['window'],
            'lag_us' => $h['lag'],
            'coroutines' => $h['co'],
            'kind' => $h['kind'],
            'mem' => $h['mem'],
            'pool' => ['total' => $h['pt'], 'idle' => $h['pi'], 'leased' => $h['pl'], 'max' => $h['pm'], 'waiters' => $h['pw']],
            'routes' => $routes,
            'queries' => $queries,
        ];
    }
}
