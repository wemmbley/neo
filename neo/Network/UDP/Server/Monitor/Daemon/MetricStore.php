<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Daemon;

use Neo\Network\UDP\Server\Monitor\Wire\Wire;
use PDO;
use Throwable;

/**
 * История метрик в отдельном sqlite-файле (не в основной БД приложения).
 *
 * Пишет только демон, один писатель, пакетно (раз в несколько секунд, одной транзакцией), поэтому блокировок
 * с приложением нет вообще: приложение сюда не заходит. Хранятся агрегаты, а не сырые запросы.
 * Любая ошибка записи гасится: потеря истории не должна останавливать мониторинг в реальном времени.
 */
final class MetricStore
{
    private ?PDO $pdo = null;

    private bool $failed = false;

    private ?string $lastError = null;

    public function __construct(
        private readonly string $path,
        private readonly int $retentionHours = 24,
    ) {}

    public function path(): string
    {
        return $this->path;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public function available(): bool
    {
        return $this->connection() !== null;
    }

    /**
     * @param array{routes: array<string, array<string, mixed>>, sql: array<int, array{0: int, 1: int, 2: int}>, text: array<int, string>, slow: list<array<string, mixed>>} $pending
     * @param array<string, mixed> $series точка ряда за интервал
     */
    public function write(int $ts, array $pending, array $series): void
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return;
        }

        try {
            $pdo->beginTransaction();

            $pdo->prepare('INSERT OR REPLACE INTO series (ts, rps, qps, p50, p95, p99, err, cpu, mem_used, mem_total) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $ts, $series['rps'] ?? 0, $series['qps'] ?? 0, $series['p50'] ?? 0, $series['p95'] ?? 0, $series['p99'] ?? 0,
                    $series['err'] ?? 0, $series['cpu'] ?? null, $series['mem_used'] ?? null, $series['mem_total'] ?? null,
                ]);

            $route = $pdo->prepare('INSERT OR REPLACE INTO route_stats (ts, route, count, err, lat_sum, lat_max, db_n, db_us, pool_us, cpu_us, hist) VALUES (?,?,?,?,?,?,?,?,?,?,?)');

            foreach ($pending['routes'] as $name => $r) {
                $route->execute([$ts, $name, $r['count'], $r['s5'], $r['lat'], $r['lat_max'], $r['db_n'], $r['db'], $r['pool'], $r['cpu'], implode(',', $r['hist'])]);
            }

            $text = $pdo->prepare('INSERT OR REPLACE INTO sql_text (hash, text) VALUES (?,?)');

            foreach ($pending['text'] as $hash => $sql) {
                $text->execute([$hash, $sql]);
            }

            $stat = $pdo->prepare('INSERT OR REPLACE INTO sql_stats (ts, hash, count, us, max_us) VALUES (?,?,?,?,?)');

            foreach ($pending['sql'] as $hash => [$count, $us, $max]) {
                $stat->execute([$ts, $hash, $count, $us, $max]);
            }

            $slow = $pdo->prepare('INSERT INTO slow (ts, route, status, ms, db_ms, pool_ms, cpu_ms, queries, pid, sql) VALUES (?,?,?,?,?,?,?,?,?,?)');

            foreach ($pending['slow'] as $s) {
                $slow->execute([$s['t'], $s['route'], $s['status'], $s['ms'], $s['db_ms'], $s['pool_ms'], $s['cpu_ms'], $s['queries'], $s['pid'], json_encode($s['sql'], JSON_UNESCAPED_UNICODE)]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /** Удаляет данные старше срока хранения. */
    public function prune(int $now): void
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return;
        }

        $limit = $now - $this->retentionHours * 3600;

        try {
            foreach (['series', 'route_stats', 'sql_stats', 'slow'] as $table) {
                $pdo->prepare("DELETE FROM {$table} WHERE ts < ?")->execute([$limit]);
            }

            $pdo->exec('DELETE FROM sql_text WHERE hash NOT IN (SELECT DISTINCT hash FROM sql_stats)');
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();
        }
    }

    /** @return list<array<string, mixed>> */
    public function series(int $fromTs): array
    {
        return $this->select('SELECT * FROM series WHERE ts >= ? ORDER BY ts', [$fromTs]);
    }

    /** Маршруты за период (сумма по интервалам, квантили из склеенных гистограмм). @return list<array<string, mixed>> */
    public function routes(int $fromTs): array
    {
        $rows = $this->select('SELECT * FROM route_stats WHERE ts >= ?', [$fromTs]);
        $merged = [];

        foreach ($rows as $row) {
            $m = &$merged[$row['route']];
            $m ??= ['count' => 0, 'err' => 0, 'lat' => 0, 'lat_max' => 0, 'db_n' => 0, 'db_us' => 0, 'pool_us' => 0, 'cpu_us' => 0, 'hist' => array_fill(0, Wire::BUCKETS, 0)];

            foreach (['count', 'err', 'db_n', 'db_us', 'pool_us', 'cpu_us'] as $key) {
                $m[$key] += (int) $row[$key];
            }

            $m['lat'] += (int) $row['lat_sum'];
            $m['lat_max'] = max($m['lat_max'], (int) $row['lat_max']);

            foreach (explode(',', (string) $row['hist']) as $i => $n) {
                if ($i < Wire::BUCKETS) {
                    $m['hist'][$i] += (int) $n;
                }
            }

            unset($m);
        }

        $out = [];

        foreach ($merged as $route => $m) {
            if ($m['count'] === 0) {
                continue;
            }

            $lat = max(1, $m['lat']);
            $out[] = [
                'route' => $route,
                'count' => $m['count'],
                'avg' => round($m['lat'] / $m['count'] / 1000, 2),
                'p50' => round(Wire::quantile($m['hist'], 0.5, $m['lat_max']), 2),
                'p95' => round(Wire::quantile($m['hist'], 0.95, $m['lat_max']), 2),
                'p99' => round(Wire::quantile($m['hist'], 0.99, $m['lat_max']), 2),
                'max' => round($m['lat_max'] / 1000, 2),
                'err' => round($m['err'] / $m['count'] * 100, 1),
                'qpr' => round($m['db_n'] / $m['count'], 1),
                'db' => round($m['db_us'] / $lat * 100),
                'pool' => round($m['pool_us'] / $lat * 100),
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function slow(int $fromTs, int $limit = 100): array
    {
        $rows = $this->select('SELECT * FROM slow WHERE ts >= ? ORDER BY ts DESC LIMIT ' . max(1, $limit), [$fromTs]);

        foreach ($rows as &$row) {
            $row['sql'] = json_decode((string) $row['sql'], true) ?: [];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function topSql(int $fromTs, int $limit = 20): array
    {
        return $this->select(
            'SELECT s.hash, COALESCE(t.text, \'#\' || s.hash) AS sql, SUM(s.count) AS count, ROUND(SUM(s.us)/1000.0, 1) AS total_ms, '
            . 'ROUND(SUM(s.us)/1000.0/SUM(s.count), 2) AS avg_ms, ROUND(MAX(s.max_us)/1000.0, 2) AS max_ms '
            . 'FROM sql_stats s LEFT JOIN sql_text t ON t.hash = s.hash WHERE s.ts >= ? GROUP BY s.hash ORDER BY SUM(s.us) DESC LIMIT ' . max(1, $limit),
            [$fromTs],
        );
    }

    // ------------------------------------------------------------------

    /** @param list<mixed> $params @return list<array<string, mixed>> */
    private function select(string $sql, array $params): array
    {
        $pdo = $this->connection();

        if ($pdo === null) {
            return [];
        }

        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);

            return $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $this->lastError = $e->getMessage();

            return [];
        }
    }

    private function connection(): ?PDO
    {
        if ($this->pdo !== null || $this->failed) {
            return $this->pdo;
        }

        try {
            $dir = dirname($this->path);

            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException("Не удалось создать каталог {$dir}");
            }

            $pdo = new PDO('sqlite:' . $this->path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 2,
            ]);

            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec('PRAGMA synchronous=NORMAL');
            $pdo->exec('CREATE TABLE IF NOT EXISTS series (ts INTEGER PRIMARY KEY, rps REAL, qps REAL, p50 REAL, p95 REAL, p99 REAL, err REAL, cpu REAL, mem_used INTEGER, mem_total INTEGER)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS route_stats (ts INTEGER, route TEXT, count INTEGER, err INTEGER, lat_sum INTEGER, lat_max INTEGER, db_n INTEGER, db_us INTEGER, pool_us INTEGER, cpu_us INTEGER, hist TEXT, PRIMARY KEY (ts, route))');
            $pdo->exec('CREATE TABLE IF NOT EXISTS sql_text (hash INTEGER PRIMARY KEY, text TEXT)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS sql_stats (ts INTEGER, hash INTEGER, count INTEGER, us INTEGER, max_us INTEGER, PRIMARY KEY (ts, hash))');
            $pdo->exec('CREATE TABLE IF NOT EXISTS slow (id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER, route TEXT, status INTEGER, ms REAL, db_ms REAL, pool_ms REAL, cpu_ms REAL, queries INTEGER, pid INTEGER, sql TEXT)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS slow_ts ON slow (ts)');

            return $this->pdo = $pdo;
        } catch (Throwable $e) {
            $this->failed = true;
            $this->lastError = $e->getMessage();

            return null;
        }
    }
}
