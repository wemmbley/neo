<?php

declare(strict_types=1);

namespace Modules\Payment\Server;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Neo\Foundation\Runtime\Loop\StreamLoop;

/**
 * Отправляет приложению вебхук о смене статуса платежа так, как это делает банк:
 * POST с JSON-состоянием платежа и подписью X-Sign = base64(HMAC-SHA256(тело, ключ)).
 *
 * Отправка НЕ блокирует песочницу. Типичный обработчик вебхука сам идёт в песочницу за `status()`;
 * если бы сервер ждал ответа приложения, оба ждали бы друг друга до таймаута. Поэтому http://
 * обслуживается неблокирующим сокетом в том же цикле событий. https:// (например, туннель) — блокирующим запросом.
 */
final class WebhookSender
{
    /** @param Closure(string): void|null $log */
    public function __construct(
        private readonly StreamLoop $loop,
        private readonly string $secret,
        private readonly ?Closure $log = null,
        private readonly float $timeout = 5.0,
    ) {}

    public function send(Invoice $invoice): void
    {
        $url = $invoice->webhookUrl;
        if ($url === null || $url === '') {
            return;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!is_array($parts) || !in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            $this->finish($invoice, $url, null, 'некорректный webhook_url');

            return;
        }

        $body = json_encode($invoice->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sign = base64_encode(hash_hmac('sha256', $body, $this->secret, true));

        $scheme === 'https'
            ? $this->sendBlocking($invoice, $url, $body, $sign)
            : $this->sendAsync($invoice, $url, $parts, $body, $sign);
    }

    /** @param array<string, mixed> $parts */
    private function sendAsync(Invoice $invoice, string $url, array $parts, string $body, string $sign): void
    {
        $host = (string) $parts['host'];
        $port = (int) ($parts['port'] ?? 80);
        $path = (($parts['path'] ?? '') !== '' ? $parts['path'] : '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        $request = "POST {$path} HTTP/1.1\r\n"
            . 'Host: ' . $host . ($port !== 80 ? ':' . $port : '') . "\r\n"
            . "Content-Type: application/json\r\n"
            . 'Content-Length: ' . strlen($body) . "\r\n"
            . "X-Sign: {$sign}\r\n"
            . "User-Agent: Neo-Payment-Sandbox\r\n"
            . "Connection: close\r\n\r\n"
            . $body;

        $socket = @stream_socket_client(
            'tcp://' . (str_contains($host, ':') ? '[' . trim($host, '[]') . ']' : $host) . ':' . $port,
            $errno,
            $error,
            0,
            STREAM_CLIENT_ASYNC_CONNECT | STREAM_CLIENT_CONNECT,
        );

        if ($socket === false) {
            $this->finish($invoice, $url, null, 'не удалось подключиться: ' . $error);

            return;
        }

        stream_set_blocking($socket, false);

        $sent = 0;
        $response = '';
        $done = false;
        $timer = 0;

        $complete = function (?int $status, ?string $problem) use (&$done, &$timer, $socket, $invoice, $url): void {
            if ($done) {
                return;
            }
            $done = true;
            $this->loop->cancel($timer);
            $this->loop->forget($socket);
            @fclose($socket);
            $this->finish($invoice, $url, $status, $problem);
        };

        $timer = $this->loop->after($this->timeout, static fn () => $complete(null, 'таймаут ответа приложения'));

        $this->loop->onWritable($socket, function () use (&$sent, &$response, $socket, $request, $complete): void {
            # Сокет «готов к записи» и при неудачном соединении: отказ видно по отсутствию адреса собеседника.
            if ($sent === 0 && @stream_socket_get_name($socket, true) === false) {
                $complete(null, 'соединение отклонено (приложение не запущено?)');

                return;
            }

            $n = @fwrite($socket, substr($request, $sent));
            if ($n === false) {
                $complete(null, 'ошибка записи в сокет');

                return;
            }

            $sent += $n;
            if ($sent < strlen($request)) {
                return;
            }

            $this->loop->offWritable($socket);
            $this->loop->onReadable($socket, function () use (&$response, $socket, $complete): void {
                $chunk = @fread($socket, 65536);
                if ($chunk !== false && $chunk !== '') {
                    $response .= $chunk;
                }

                if (($chunk === '' || $chunk === false) && feof($socket)) {
                    $status = preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $response, $m) === 1 ? (int) $m[1] : null;
                    $complete($status, $status === null ? 'приложение закрыло соединение без ответа' : null);
                }
            });
        });
    }

    private function sendBlocking(Invoice $invoice, string $url, string $body, string $sign): void
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nX-Sign: {$sign}\r\nUser-Agent: Neo-Payment-Sandbox\r\n",
            'content' => $body,
            'timeout' => $this->timeout,
            'ignore_errors' => true,
        ]]);

        $result = @file_get_contents($url, false, $context);
        $status = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }

        $this->finish($invoice, $url, $status, $result === false && $status === null ? 'не удалось выполнить запрос' : null);
    }

    private function finish(Invoice $invoice, string $url, ?int $status, ?string $problem): void
    {
        $failed = $status === null || $status < 200 || $status >= 300;
        $problem ??= $failed ? "приложение ответило HTTP {$status}" : null;

        $invoice->deliveries[] = [
            'at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
            'status' => $status,
            'error' => $problem,
        ];

        if ($this->log !== null) {
            ($this->log)(sprintf(
                'webhook %s → %s: %s',
                $invoice->id,
                $url,
                $problem === null ? "HTTP {$status}" : "ошибка, {$problem}",
            ));
        }
    }
}
