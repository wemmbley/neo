<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

/**
 * Отдача статики из public/ для сервера разработки (то, что `php -S` делал сам).
 *
 * Отдаются только существующие файлы внутри корня; скрипты (.php, .phtml), скрытые файлы и каталоги
 * пропускаются, их обрабатывает приложение. Поддерживаются ETag, Last-Modified и 304.
 */
final class StaticFiles
{
    private const array MIME = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8', 'map' => 'application/json; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml; charset=utf-8', 'csv' => 'text/csv; charset=utf-8',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
        'pdf' => 'application/pdf', 'zip' => 'application/zip', 'wasm' => 'application/wasm',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav',
    ];

    private readonly string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim((string) (realpath($root) ?: $root), '/\\');
    }

    /** Абсолютный путь файла для URL-пути или null, если это не статика. */
    public function resolve(string $urlPath): ?string
    {
        $decoded = rawurldecode($urlPath);

        if ($decoded === '' || $decoded === '/' || str_contains($decoded, "\0") || str_ends_with($decoded, '/')) {
            return null;
        }

        foreach (explode('/', $decoded) as $segment) {
            if ($segment !== '' && $segment[0] === '.') {
                return null; # .env, .git, «..»
            }
        }

        $extension = strtolower(pathinfo($decoded, PATHINFO_EXTENSION));

        if ($extension === '' || in_array($extension, ['php', 'phtml', 'phar', 'inc', 'env'], true)) {
            return null;
        }

        $real = realpath($this->root . str_replace('/', DIRECTORY_SEPARATOR, $decoded));

        if ($real === false || !is_file($real) || !is_readable($real)) {
            return null;
        }

        # Симлинк (например storage:link) может вести за пределы public/: так и задумано, но только через сам корень.
        $candidate = $this->root . str_replace('/', DIRECTORY_SEPARATOR, $decoded);

        if (!str_starts_with($real, $this->root . DIRECTORY_SEPARATOR) && !is_link(dirname($candidate)) && !is_link($candidate)) {
            return null;
        }

        return $real;
    }

    public function serve(ParsedRequest $request, Connection $connection): bool
    {
        if ($request->method !== 'GET' && $request->method !== 'HEAD') {
            return false;
        }

        $path = $this->resolve($request->path);

        if ($path === null) {
            return false;
        }

        $size = (int) filesize($path);
        $mtime = (int) filemtime($path);
        $etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $headers = [
            'Content-Type' => self::MIME[$extension] ?? 'application/octet-stream',
            'ETag' => $etag,
            'Last-Modified' => gmdate('D, d M Y H:i:s', $mtime) . ' GMT',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $ifNoneMatch = $request->header('If-None-Match');
        $ifModified = $request->header('If-Modified-Since');

        if (($ifNoneMatch !== null && trim($ifNoneMatch) === $etag)
            || ($ifNoneMatch === null && $ifModified !== null && strtotime($ifModified) >= $mtime)
        ) {
            $connection->respond(304, $headers);

            return true;
        }

        $connection->respondFile(200, $headers, $path, $size);

        return true;
    }
}
