<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

use Closure;
use Neo\Foundation\Runtime\Lifecycle;
use Neo\Network\Http\FileResponse;
use Neo\Network\Http\HttpKernel;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Neo\Security\Ddos\Gate;
use Neo\Security\Ddos\GateRequest;
use Throwable;

/**
 * Мост между сервером на сокетах и приложением: ParsedRequest → Request → HttpKernel::serve() → Response → сокет.
 *
 * Работает как «sync-воркер» без Swoole: запросы обрабатываются по одному, состояние между ними сбрасывает
 * {@see Lifecycle::requestEnd()}. Статика из public/ отдаётся до ядра, как это делал `php -S`.
 *
 * Ограничения долгоживущего процесса: exit()/die() в коде приложения завершат воркер целиком
 * (с воркерами их перезапускает родитель), а multipart-файлы лежат во временной папке и не проходят
 * is_uploaded_file() (как и в Swoole).
 */
final class KernelHandler
{
    /** @var Closure(Throwable): void|null */
    private ?Closure $onError = null;

    public function __construct(
        private readonly HttpKernel $http,
        private readonly ?Lifecycle $lifecycle = null,
        private readonly ?StaticFiles $static = null,
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 8000,
        private readonly ?Gate $gate = null,
    ) {}

    /** @param Closure(Throwable): void $callback */
    public function onError(Closure $callback): void
    {
        $this->onError = $callback;
    }

    public function __invoke(ParsedRequest $parsed, Connection $connection): void
    {
        # Защита от DDoS стоит первой: и статика, и приложение дальше только для тех, кого пропустил гейт.
        $gateRequest = null;

        if ($this->gate !== null) {
            try {
                $gateRequest = new GateRequest(
                    $parsed->method,
                    $parsed->path,
                    $parsed->query,
                    $connection->remoteAddress,
                    $parsed->headers,
                    self::cookies($parsed->headers['cookie'] ?? ''),
                    self::form($parsed),
                );
                $answer = $this->gate->handle($gateRequest);
            } catch (Throwable $e) {
                $answer = null;
                $gateRequest = null;

                if ($this->onError !== null) {
                    ($this->onError)($e);
                }
            }

            if ($answer !== null) {
                $connection->respond($answer->status, $answer->allHeaders(), $answer->body);

                return;
            }
        }

        $began = microtime(true);

        try {
            $this->process($parsed, $connection);
        } finally {
            if ($gateRequest !== null) {
                try {
                    $this->gate?->finish($gateRequest, (microtime(true) - $began) * 1000);
                } catch (Throwable) {
                }
            }
        }
    }

    /** @return array<string, string> */
    private static function cookies(string $header): array
    {
        $cookies = [];

        foreach (explode(';', $header) as $pair) {
            $eq = strpos($pair, '=');

            if ($eq !== false) {
                $name = trim(substr($pair, 0, $eq));

                if ($name !== '' && !isset($cookies[$name])) {
                    $cookies[$name] = urldecode(trim(substr($pair, $eq + 1), " \t\""));
                }
            }
        }

        return $cookies;
    }

    /** Поля формы нужны гейту только для ответа на капчу. @return array<string, string> */
    private static function form(ParsedRequest $parsed): array
    {
        if ($parsed->method !== 'POST' || strlen($parsed->body) > 4096
            || !str_starts_with(strtolower($parsed->headers['content-type'] ?? ''), 'application/x-www-form-urlencoded')) {
            return [];
        }

        parse_str($parsed->body, $post);

        return array_filter($post, 'is_string');
    }

    private function process(ParsedRequest $parsed, Connection $connection): void
    {
        if ($this->static?->serve($parsed, $connection)) {
            return;
        }

        $temps = [];
        $level = ob_get_level();
        ob_start();

        try {
            [$request, $temps] = $this->makeRequest($parsed, $connection);

            $this->http->serve($request, function (Response $response) use ($connection): void {
                $this->emit($response, $connection);
            });
        } catch (Throwable $e) {
            if ($this->onError !== null) {
                ($this->onError)($e);
            }

            if ($connection->isStreaming()) {
                # Поток уже начат: 500 не отправить, а без закрытия соединение зависло бы навсегда.
                $connection->close();
            } elseif (!$connection->hasResponded()) {
                $connection->respond(500, ['Content-Type' => 'text/plain; charset=utf-8'], "500 Server Error\n");
            }
        } finally {
            # Случайный echo приложения не должен утекать в консоль сервера или ломать протокол.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $this->lifecycle?->requestEnd();

            foreach ($temps as $path) {
                @unlink($path);
            }
        }

        if (!$connection->hasResponded()) {
            $connection->respond(500, ['Content-Type' => 'text/plain; charset=utf-8'], "500 Server Error\n");
        }
    }

    /**
     * @return array{0: Request, 1: list<string>} запрос и временные файлы загрузок
     */
    public function makeRequest(ParsedRequest $parsed, Connection $connection): array
    {
        $server = [
            'REQUEST_METHOD' => $parsed->method,
            'REQUEST_URI' => $parsed->path . ($parsed->query !== '' ? '?' . $parsed->query : ''),
            'QUERY_STRING' => $parsed->query,
            'SERVER_PROTOCOL' => 'HTTP/' . $parsed->version,
            'SERVER_NAME' => $this->host,
            'SERVER_PORT' => $this->port,
            'REMOTE_ADDR' => $connection->remoteAddress,
            'REMOTE_PORT' => $connection->remotePort,
            'SCRIPT_NAME' => '',
            'HTTPS' => 'off',
            'REQUEST_TIME' => time(),
            'REQUEST_TIME_FLOAT' => microtime(true),
        ];

        foreach ($parsed->headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        if (isset($parsed->headers['content-type'])) {
            $server['CONTENT_TYPE'] = $parsed->headers['content-type'];
        }

        if (isset($parsed->headers['content-length'])) {
            $server['CONTENT_LENGTH'] = $parsed->headers['content-length'];
        }

        $get = [];

        if ($parsed->query !== '') {
            parse_str($parsed->query, $get);
        }

        $cookies = [];

        if (isset($parsed->headers['cookie'])) {
            foreach (explode(';', $parsed->headers['cookie']) as $pair) {
                $eq = strpos($pair, '=');

                if ($eq !== false) {
                    $name = trim(substr($pair, 0, $eq));

                    if ($name !== '' && !isset($cookies[$name])) {
                        $cookies[$name] = urldecode(trim(substr($pair, $eq + 1), " \t\""));
                    }
                }
            }
        }

        $post = [];
        $files = [];
        $temps = [];
        $content = $parsed->body;
        $type = strtolower($parsed->headers['content-type'] ?? '');

        if (str_starts_with($type, 'application/x-www-form-urlencoded')) {
            parse_str($content, $post);
        } elseif (str_starts_with($type, 'multipart/form-data')) {
            $boundary = Multipart::boundary($parsed->headers['content-type']);

            if ($boundary !== null) {
                [$post, $files, $temps] = Multipart::parse($content, $boundary);
                $content = ''; # как php://input в SAPI: для multipart тело пустое
            }
        }

        return [new Request($get, $post, [], $cookies, $files, $server, $content), $temps];
    }

    private function emit(Response $response, Connection $connection): void
    {
        $headers = [];

        foreach ($response->headers()->toArray() as $name => $values) {
            $headers[$name] = array_values((array) $values);
        }

        $cookies = [];

        foreach ($response->cookies() as $cookie) {
            $cookies[] = $cookie->toHeader();
        }

        if ($cookies !== []) {
            $headers['Set-Cookie'] = [...($headers['Set-Cookie'] ?? []), ...$cookies];
        }

        $status = $response->status();

        if ($response instanceof FileResponse) {
            $path = $response->path();
            $connection->respondFile($status, $headers, $path, (int) filesize($path));

            return;
        }

        if ($response->isStreamed() && !$response->isHeadResponse() && !$response->isEmpty()) {
            $connection->startStream($status, $headers);

            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            $response->streamTo(static function (string $chunk) use ($connection): void {
                # Клиент ушёл или завис: бесконечный поток обязан остановиться, иначе воркер занят навсегда.
                if (!$connection->writeChunkBlocking($chunk)) {
                    throw new \RuntimeException('Клиент закрыл соединение во время потока.');
                }
            });

            $connection->end();

            return;
        }

        $connection->respond($status, $headers, $response->getContent());
    }
}
