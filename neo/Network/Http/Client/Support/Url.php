<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Support;

use InvalidArgumentException;

/** Работа с URL: проверка, склейка с базовым адресом, query, разрешение редиректов по RFC 3986. */
final class Url
{
    private const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    /** @throws InvalidArgumentException Если это не абсолютный http(s)-адрес с хостом. */
    public static function assertValid(string $url): void
    {
        if (preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            # Пробелы и управляющие символы в URL: либо ошибка, либо попытка инъекции в строку запроса.
            throw new InvalidArgumentException('URL содержит пробелы или управляющие символы: ' . self::safe($url));
        }

        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('Ожидается абсолютный URL вида https://host/path, получено: ' . self::safe($url));
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Поддерживаются только http и https, получено: ' . $parts['scheme']);
        }
    }

    /** URL без query, фрагмента и логина с паролем: безопасен для сообщений об ошибках и логов. */
    public static function safe(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['host'])) {
            return '[некорректный URL]';
        }

        return ($parts['scheme'] ?? 'http') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '');
    }

    /** `scheme://host:port` в нормальной форме: по нему решается, «тот же ли это сервер» при редиректе. */
    public static function origin(string $url): string
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? 'http');
        $port = $parts['port'] ?? self::DEFAULT_PORTS[$scheme] ?? 0;

        return $scheme . '://' . strtolower($parts['host'] ?? '') . ':' . $port;
    }

    /** Склеивает базовый адрес с путём. Абсолютный URL в $path базовый адрес отменяет. */
    public static function join(string $base, string $path): string
    {
        if ($base === '' || preg_match('#^[a-z][a-z0-9+.\-]*://#i', $path) === 1) {
            return $path;
        }

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }

    /** @param array<string, mixed>|string $query */
    public static function withQuery(string $url, array|string $query): string
    {
        $query = is_array($query) ? http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ltrim($query, '?&');

        if ($query === '') {
            return $url;
        }

        $fragment = '';

        if (($pos = strpos($url, '#')) !== false) {
            $fragment = substr($url, $pos);
            $url = substr($url, 0, $pos);
        }

        $separator = !str_contains($url, '?') ? '?' : (str_ends_with($url, '?') || str_ends_with($url, '&') ? '' : '&');

        return $url . $separator . $query . $fragment;
    }

    /** Абсолютный адрес по значению заголовка Location (RFC 3986, раздел 5). Фрагмент отбрасывается. */
    public static function resolve(string $base, string $location): string
    {
        $location = trim($location);

        if (($pos = strpos($location, '#')) !== false) {
            $location = substr($location, 0, $pos);
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $location) === 1) {
            return $location;
        }

        $b = parse_url($base) ?: [];
        $scheme = $b['scheme'] ?? 'http';

        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }

        $origin = $scheme . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        $basePath = $b['path'] ?? '/';

        if ($location === '') {
            return $origin . $basePath . (isset($b['query']) ? '?' . $b['query'] : '');
        }

        if ($location[0] === '?') {
            return $origin . $basePath . $location;
        }

        $query = '';

        if (($pos = strpos($location, '?')) !== false) {
            $query = substr($location, $pos);
            $location = substr($location, 0, $pos);
        }

        $path = $location[0] === '/'
            ? $location
            : substr($basePath, 0, (int) strrpos($basePath, '/') + 1) . $location;

        return $origin . self::removeDotSegments($path) . $query;
    }

    private static function removeDotSegments(string $path): string
    {
        $out = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                if (count($out) > 1) {
                    array_pop($out);
                }
            } elseif ($segment !== '.') {
                $out[] = $segment;
            }
        }

        $last = basename($path);
        $result = implode('/', $out);

        # Путь, оканчивающийся на «/.» или «/..», остаётся «директорией».
        if ($last === '.' || $last === '..') {
            $result = rtrim($result, '/') . '/';
        }

        return $result === '' ? '/' : $result;
    }
}
