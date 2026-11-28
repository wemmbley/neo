<?php

declare(strict_types=1);

/**
 * Сырой TCP-сервер с заранее заготовленными «кривыми» HTTP-ответами: то, что `php -S` отдать не может.
 * Запуск: php raw_server.php <порт>. Ответ выбирается по пути запроса.
 */

$port = (int) ($argv[1] ?? 0);
$server = stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $error);

if ($server === false) {
    fwrite(STDERR, "listen failed: {$error}\n");
    exit(1);
}

$responses = [
    # 100 Continue, а за ним настоящий ответ 404: первая статус-строка врёт, что всё хорошо.
    '/continue-404' => "HTTP/1.1 100 Continue\r\n\r\nHTTP/1.1 404 Not Found\r\nContent-Length: 4\r\nConnection: close\r\n\r\nnope",
    '/early-hints-200' => "HTTP/1.1 103 Early Hints\r\nLink: </a.css>; rel=preload\r\n\r\nHTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok",
    '/no-reason-418' => "HTTP/1.1 418\r\nContent-Length: 0\r\nConnection: close\r\n\r\n",
    # Content-Length обещает 100 байт, приходит 5 и соединение закрывается.
    '/truncated' => "HTTP/1.1 200 OK\r\nContent-Length: 100\r\nConnection: close\r\n\r\nshort",
    '/garbage' => "THIS IS NOT HTTP\r\n\r\n",
    # Только 100 Continue и обрыв: итогового ответа нет.
    '/only-continue' => "HTTP/1.1 100 Continue\r\n\r\n",
    # Нестандартная статус-строка, которую cURL считает за HTTP 200 (ALIAS), а мы нет.
    '/icy' => "ICY 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok",
    '/chunked-trailer-503' => "HTTP/1.1 503 Service Unavailable\r\nTransfer-Encoding: chunked\r\nTrailer: X-T\r\nConnection: close\r\n\r\n5\r\nhello\r\n0\r\nX-T: 1\r\n\r\n",
    '/folded' => "HTTP/1.1 200 OK\r\nX-Long: first\r\n second\r\nContent-Length: 0\r\nConnection: close\r\n\r\n",
    '/redirect-loop' => "HTTP/1.1 302 Found\r\nLocation: /redirect-loop\r\nContent-Length: 0\r\nConnection: close\r\n\r\n",
    '/redirect-no-location' => "HTTP/1.1 302 Found\r\nContent-Length: 0\r\nConnection: close\r\n\r\n",
];

while (true) {
    $client = @stream_socket_accept($server, 60);

    if ($client === false) {
        continue;
    }

    stream_set_timeout($client, 5);
    $request = '';

    while (!str_contains($request, "\r\n\r\n")) {
        $chunk = fread($client, 8192);

        if ($chunk === '' || $chunk === false) {
            break;
        }

        $request .= $chunk;
    }

    preg_match('#^(\S+) (\S+)#', $request, $m);
    $method = $m[1] ?? '';
    $target = parse_url($m[2] ?? '/', PHP_URL_PATH) ?? '/';

    if ($method === 'CONNECT') {
        # Прокси-туннель: «200 Connection established», затем ответ на запрос внутри туннеля: настоящий 404.
        fwrite($client, "HTTP/1.1 200 Connection established\r\n\r\n");
        $inner = '';

        while (!str_contains($inner, "\r\n\r\n")) {
            $chunk = fread($client, 8192);

            if ($chunk === '' || $chunk === false) {
                break;
            }

            $inner .= $chunk;
        }

        fwrite($client, "HTTP/1.1 404 Not Found\r\nContent-Length: 9\r\nConnection: close\r\n\r\ninner-404");
    } else {
        fwrite($client, $responses[$target] ?? "HTTP/1.1 500 Internal Server Error\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
    }

    fclose($client);
}
