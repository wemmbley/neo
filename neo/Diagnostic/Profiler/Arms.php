<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

/**
 * «Взведённые» роуты: администратор просит записать профиль следующих N запросов к роуту.
 * Хранится в одном файле arms.json; читается до автозагрузки (см. {@see Standalone}),
 * поэтому класс самодостаточен.
 *
 * Запись: {key: "GET /posts/{id}", method: "GET", regex: "#^/posts/[^/]+/?$#", left: 3, until: 1700000000}
 */
final class Arms
{
    private const string FILE = 'arms.json';

    /** Превращает шаблон роута (/posts/{id}) в регулярное выражение по пути. */
    public static function regex(string $uri): string
    {
        $uri = '/' . trim($uri, '/');
        $out = '';

        foreach (preg_split('/(\{[^}]+\})/', $uri, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if ($part[0] === '{') {
                $optional = str_ends_with($part, '?}');
                $out .= $optional ? '(?:[^/]+)?' : '[^/]+';

                continue;
            }

            $out .= preg_quote($part, '#');
        }

        return '#^' . $out . '/?$#';
    }

    /** @return list<array{key: string, method: string, regex: string, left: int, until: int}> */
    public static function all(string $dir): array
    {
        $file = $dir . DIRECTORY_SEPARATOR . self::FILE;

        if (!is_file($file)) {
            return [];
        }

        $data = json_decode((string) @file_get_contents($file), true);
        $now = time();
        $list = [];

        foreach (is_array($data) ? $data : [] as $arm) {
            if (is_array($arm) && isset($arm['key'], $arm['regex']) && (int) ($arm['left'] ?? 0) > 0 && (int) ($arm['until'] ?? 0) > $now) {
                $list[] = [
                    'key' => (string) $arm['key'],
                    'method' => (string) ($arm['method'] ?? 'GET'),
                    'regex' => (string) $arm['regex'],
                    'left' => (int) $arm['left'],
                    'until' => (int) $arm['until'],
                ];
            }
        }

        return $list;
    }

    /** Подходит ли запрос под какой-нибудь взведённый роут (приблизительно, по пути). */
    public static function match(string $dir, string $method, string $path): bool
    {
        foreach (self::all($dir) as $arm) {
            if ($arm['method'] === strtoupper($method) && @preg_match($arm['regex'], $path) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function arm(string $dir, string $key, string $method, string $uri, int $count, int $ttl): void
    {
        self::update($dir, static function (array $arms) use ($key, $method, $uri, $count, $ttl): array {
            $arms = array_values(array_filter($arms, static fn (array $a): bool => $a['key'] !== $key));
            $arms[] = [
                'key' => $key,
                'method' => strtoupper($method),
                'regex' => self::regex($uri),
                'left' => max(1, $count),
                'until' => time() + max(10, $ttl),
            ];

            return array_slice($arms, -50);
        });
    }

    public static function disarm(string $dir, string $key): void
    {
        self::update($dir, static fn (array $arms): array => array_values(array_filter($arms, static fn (array $a): bool => $a['key'] !== $key)));
    }

    /** Записан профиль по роуту key: уменьшает счётчик. Возвращает true, если роут был взведён. */
    public static function consume(string $dir, string $key): bool
    {
        $found = false;

        self::update($dir, static function (array $arms) use ($key, &$found): array {
            foreach ($arms as $i => $arm) {
                if ($arm['key'] === $key) {
                    $found = true;
                    $arms[$i]['left']--;
                }
            }

            return array_values(array_filter($arms, static fn (array $a): bool => $a['left'] > 0));
        });

        return $found;
    }

    /** @param callable(list<array<string, mixed>>): list<array<string, mixed>> $change */
    private static function update(string $dir, callable $change): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }

        $handle = @fopen($dir . DIRECTORY_SEPARATOR . self::FILE, 'c+');

        if ($handle === false) {
            return;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }

            $current = self::all($dir);
            $next = $change($current);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($next, JSON_UNESCAPED_SLASHES));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
