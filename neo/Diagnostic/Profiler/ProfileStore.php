<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

/**
 * Файловое хранилище профилей по роутам.
 *
 *   <dir>/<slug>/index.json           сводка роута и список последних запусков
 *   <dir>/<slug>/<id>.json[.gz]       отчёт одного запуска (ProfileAnalyzer)
 *   <dir>/arms.json                   взведённые роуты (см. Arms)
 *
 * Роут определяется ключом «METHOD /uri/{шаблон}», поэтому /posts/1 и /posts/2 попадают в одну папку.
 * Хранится не больше $keep запусков на роут и не больше $maxRoutes роутов (старые стираются).
 */
final class ProfileStore
{
    private const string NO_ROUTE = '[no route]';

    public function __construct(
        private readonly string $dir,
        private readonly int $keep = 20,
        private readonly int $maxRoutes = 200,
    ) {}

    public static function fromConfig(): self
    {
        $path = (string) config('profiler.path', 'app/Storage/Profiler');

        return new self(
            Standalone::dir(base_path(), $path),
            max(1, (int) config('profiler.keep', 20)),
            max(1, (int) config('profiler.max_routes', 200)),
        );
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** Ключ роута: «GET /posts/{id}». Без найденного роута все запросы падают в одну корзину. */
    public static function key(string $method, ?string $uri): string
    {
        $method = strtoupper($method);

        return $uri === null || $uri === '' ? $method . ' ' . self::NO_ROUTE : $method . ' /' . trim($uri, '/');
    }

    public static function slug(string $key): string
    {
        $text = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $key));
        $text = trim($text, '-');

        return substr($text === '' ? 'route' : $text, 0, 90) . '-' . substr(hash('crc32b', $key), 0, 6);
    }

    /**
     * @param array<string, mixed> $report
     * @param array{status?: int, url?: string, exception?: string, origin?: string} $context
     * @return string id запуска
     */
    public function save(string $method, ?string $uri, array $report, array $context = []): string
    {
        $key = self::key($method, $uri);
        $slug = self::slug($key);
        $folder = $this->dir . DIRECTORY_SEPARATOR . $slug;

        if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new \RuntimeException('Не удалось создать папку профилей: ' . $folder);
        }

        $id = sprintf('%d-%s', (int) (microtime(true) * 1000), bin2hex(random_bytes(3)));
        $json = (string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $gz = function_exists('gzencode');
        $file = $folder . DIRECTORY_SEPARATOR . $id . ($gz ? '.json.gz' : '.json');

        $this->write($file, $gz ? (string) gzencode($json, 4) : $json);

        $summary = [
            'id' => $id,
            'at' => (int) floor(microtime(true)),
            'wt' => (float) ($report['meta']['wt'] ?? 0),
            'cpu' => $report['meta']['cpu'] ?? null,
            'pmu' => $report['meta']['pmu'] ?? null,
            'calls' => (int) ($report['meta']['calls'] ?? 0),
            'status' => (int) ($context['status'] ?? 0),
            'url' => (string) ($context['url'] ?? ''),
            'exception' => (string) ($context['exception'] ?? ''),
            'origin' => (string) ($context['origin'] ?? ''),
            'size' => strlen($json),
        ];

        $this->locked($folder, function (array $index) use ($key, $method, $uri, $summary, $folder): array {
            $runs = $index['runs'] ?? [];
            array_unshift($runs, $summary);

            foreach (array_slice($runs, $this->keep) as $old) {
                $this->unlinkRun($folder, (string) $old['id']);
            }

            return [
                'key' => $key,
                'method' => strtoupper($method),
                'uri' => $uri === null ? '' : '/' . trim($uri, '/'),
                'runs' => array_slice($runs, 0, $this->keep),
            ];
        });

        $this->prune();

        return $id;
    }

    /**
     * Роуты с профилями: самые свежие первыми.
     *
     * @return list<array<string, mixed>>
     */
    public function routes(): array
    {
        $list = [];

        foreach ($this->folders() as $slug) {
            $index = $this->index($slug);
            $runs = $index['runs'] ?? [];

            if ($runs === []) {
                continue;
            }

            $times = array_column($runs, 'wt');

            $list[] = [
                'slug' => $slug,
                'key' => (string) ($index['key'] ?? $slug),
                'method' => (string) ($index['method'] ?? ''),
                'uri' => (string) ($index['uri'] ?? ''),
                'runs' => count($runs),
                'last_at' => (int) $runs[0]['at'],
                'last_wt' => (float) $runs[0]['wt'],
                'avg_wt' => round(array_sum($times) / count($times), 3),
                'max_wt' => (float) max($times),
            ];
        }

        usort($list, static fn (array $a, array $b): int => $b['last_at'] <=> $a['last_at']);

        return $list;
    }

    /** @return list<array<string, mixed>> */
    public function runs(string $slug): array
    {
        return $this->valid($slug) ? ($this->index($slug)['runs'] ?? []) : [];
    }

    /** @return array<string, mixed>|null */
    public function run(string $slug, string $id): ?array
    {
        if (!$this->valid($slug) || preg_match('/^\d{10,}-[a-f0-9]{6}$/', $id) !== 1) {
            return null;
        }

        $base = $this->dir . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . $id;

        foreach (['.json.gz', '.json'] as $ext) {
            if (!is_file($base . $ext)) {
                continue;
            }

            $raw = (string) @file_get_contents($base . $ext);
            $json = $ext === '.json.gz' ? (function_exists('gzdecode') ? (string) @gzdecode($raw) : '') : $raw;
            $data = json_decode($json, true);

            return is_array($data) ? $data : null;
        }

        return null;
    }

    /** Удаляет запуск (или все запуски роута, если $id = null). */
    public function forget(string $slug, ?string $id = null): void
    {
        if (!$this->valid($slug)) {
            return;
        }

        $folder = $this->dir . DIRECTORY_SEPARATOR . $slug;

        if ($id === null) {
            foreach (glob($folder . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($folder);

            return;
        }

        if (preg_match('/^\d{10,}-[a-f0-9]{6}$/', $id) !== 1) {
            return;
        }

        $this->unlinkRun($folder, $id);
        $this->locked($folder, static function (array $index) use ($id): array {
            $index['runs'] = array_values(array_filter($index['runs'] ?? [], static fn (array $r): bool => $r['id'] !== $id));

            return $index;
        });
    }

    public function valid(string $slug): bool
    {
        return preg_match('/^[a-z0-9-]{1,120}$/', $slug) === 1 && is_dir($this->dir . DIRECTORY_SEPARATOR . $slug);
    }

    /** @return array<string, mixed> */
    private function index(string $slug): array
    {
        $file = $this->dir . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . 'index.json';
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }

    /** @return list<string> */
    private function folders(): array
    {
        $out = [];

        foreach (glob($this->dir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $path) {
            $out[] = basename($path);
        }

        return $out;
    }

    /** Лишние роуты (сверх лимита) стираются по давности последнего запуска. */
    private function prune(): void
    {
        $folders = $this->folders();

        if (count($folders) <= $this->maxRoutes) {
            return;
        }

        $routes = $this->routes();
        usort($routes, static fn (array $a, array $b): int => $a['last_at'] <=> $b['last_at']);

        foreach (array_slice($routes, 0, count($folders) - $this->maxRoutes) as $route) {
            $this->forget((string) $route['slug']);
        }
    }

    private function unlinkRun(string $folder, string $id): void
    {
        foreach (['.json.gz', '.json'] as $ext) {
            @unlink($folder . DIRECTORY_SEPARATOR . $id . $ext);
        }
    }

    private function write(string $file, string $content): void
    {
        $tmp = $file . '.' . bin2hex(random_bytes(3)) . '.tmp';

        if (@file_put_contents($tmp, $content) === false || !@rename($tmp, $file)) {
            @unlink($tmp);

            throw new \RuntimeException('Не удалось записать профиль: ' . $file);
        }
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    private function locked(string $folder, callable $change): void
    {
        $handle = @fopen($folder . DIRECTORY_SEPARATOR . 'index.json', 'c+');

        if ($handle === false) {
            return;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }

            $current = json_decode((string) stream_get_contents($handle), true);
            $next = $change(is_array($current) ? $current : []);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
