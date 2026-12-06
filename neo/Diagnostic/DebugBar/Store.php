<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar;

/**
 * Файловое хранилище запросов дебагбара. Нужно, чтобы панель могла забрать данные XHR/fetch-запросов,
 * редиректов и свежие дампы по кнопке refresh. Id запроса случайный (96 бит) и работает как ключ доступа.
 * Хранится не больше `keep` последних запросов; запись атомарная.
 */
final class Store
{
    private static int $writes = 0;

    public static function dir(): string
    {
        $configured = trim((string) DebugBar::config('path', 'app/Storage/Debugbar'));
        $absolute = str_starts_with($configured, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $configured) === 1;

        return $absolute ? $configured : rtrim(base_path(), '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $configured);
    }

    /** 16 случайных hex-символов (ключ доступа) и 8 hex отпечатка IP: по ним refresh находит запросы того же клиента. */
    public static function newId(string $ip): string
    {
        return bin2hex(random_bytes(8)) . self::ipTag($ip);
    }

    public static function ipTag(string $ip): string
    {
        return hash('crc32b', $ip);
    }

    /**
     * Запросы этого клиента (по IP), сохранённые позже $after (unix-время, секунды), новые первыми.
     *
     * @return list<array{id: string, at: int}>
     */
    public static function latest(string $ip, int $after, int $limit = 30): array
    {
        $tag = self::ipTag($ip);
        $out = [];

        foreach (glob(self::dir() . DIRECTORY_SEPARATOR . '????????????????' . $tag . '.json') ?: [] as $file) {
            $time = (int) @filemtime($file);

            if ($time >= $after) {
                $out[] = ['id' => basename($file, '.json'), 'at' => $time];
            }
        }

        usort($out, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return array_slice($out, 0, $limit);
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^[a-f0-9]{24}$/', $id) === 1;
    }

    public static function put(string $id, string $json): void
    {
        if (!self::validId($id)) {
            return;
        }

        $dir = self::dir();

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $id . '.json';
        $tmp = $path . '.' . bin2hex(random_bytes(3)) . '.tmp';

        if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $path)) {
            @unlink($tmp);

            return;
        }

        if (++self::$writes % 10 === 0) {
            self::prune($dir);
        }
    }

    public static function get(string $id): ?string
    {
        if (!self::validId($id)) {
            return null;
        }

        $path = self::dir() . DIRECTORY_SEPARATOR . $id . '.json';
        $json = is_file($path) ? @file_get_contents($path) : false;

        return $json === false ? null : $json;
    }

    private static function prune(string $dir): void
    {
        $keep = max(10, (int) DebugBar::config('keep', 60));
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [];

        if (count($files) <= $keep) {
            return;
        }

        usort($files, static fn (string $a, string $b): int => (int) @filemtime($b) <=> (int) @filemtime($a));

        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }
}
