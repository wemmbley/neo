<?php

declare(strict_types=1);

/**
 * Роутер для `php -S`: настоящий HTTP-сервер для тестов клиента.
 *
 *   /status/{код}            отвечает этим статусом, тело {"error": ...} для 4xx/5xx
 *   /echo                    возвращает метод, query, заголовки и тело запроса JSON-ом
 *   /redirect/{n}/{статус}   n раз редиректит с этим статусом и заканчивает на /echo
 *   /redirect-to?to=&status= один редирект на произвольный адрес
 *   /slow?seconds=           отвечает с задержкой
 *   /gzip                    сжатое тело
 *   /bytes?n=                n байт
 *   /headers                 несколько Set-Cookie
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$headers = function_exists('getallheaders') ? getallheaders() : [];

header('Content-Type: application/json');

if (preg_match('#^/status/(\d{3})$#', $path, $m)) {
    $code = (int) $m[1];
    http_response_code($code);

    if ($code >= 400) {
        echo json_encode(['error' => "status {$code}"]);
    } elseif ($code !== 204 && $code !== 304) {
        echo json_encode(['status' => $code]);
    }

    return;
}

if ($path === '/echo') {
    echo json_encode([
        'method' => $_SERVER['REQUEST_METHOD'],
        'query' => $_GET,
        'headers' => $headers,
        'body' => file_get_contents('php://input'),
        'post' => $_POST,
        'files' => array_map(static fn (array $f): array => ['name' => $f['name'], 'size' => $f['size']], $_FILES),
    ]);

    return;
}

if (preg_match('#^/redirect/(\d+)/(\d{3})$#', $path, $m)) {
    $left = (int) $m[1];
    http_response_code((int) $m[2]);
    header('Location: ' . ($left > 1 ? "/redirect/" . ($left - 1) . "/{$m[2]}" : '/echo'));

    return;
}

if ($path === '/redirect-to') {
    http_response_code((int) ($_GET['status'] ?? 302));
    header('Location: ' . $_GET['to']);

    return;
}

if ($path === '/slow') {
    usleep((int) (((float) ($_GET['seconds'] ?? 1)) * 1_000_000));
    echo json_encode(['slow' => true]);

    return;
}

if ($path === '/gzip') {
    header('Content-Encoding: gzip');
    echo gzencode(json_encode(['gzip' => true]));

    return;
}

if ($path === '/bytes') {
    header('Content-Type: application/octet-stream');
    echo str_repeat('x', (int) ($_GET['n'] ?? 10));

    return;
}

if ($path === '/headers') {
    header('Set-Cookie: a=1', false);
    header('Set-Cookie: b=2', false);
    header('X-Multi: one', false);
    header('X-Multi: two', false);
    echo '{}';

    return;
}

http_response_code(404);
echo json_encode(['error' => 'no route', 'path' => $path]);
