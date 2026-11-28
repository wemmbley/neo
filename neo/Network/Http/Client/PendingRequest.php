<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client;

use Closure;
use InvalidArgumentException;
use Neo\Network\Http\Client\Exceptions\ConnectionException;
use Neo\Network\Http\Client\Exceptions\RequestException;
use Neo\Network\Http\Client\Support\Headers;
use Neo\Network\Http\Client\Support\MultipartBody;
use Neo\Network\Http\Client\Support\Url;
use Neo\Network\Http\Client\Transport\Transport;
use Stringable;
use Throwable;

/**
 * Построитель запроса в стиле Laravel (`Http::withToken(...)->acceptJson()->post(...)`).
 *
 *   $response = Http::baseUrl('https://api.example.com')
 *       ->withToken($token)
 *       ->timeout(5)
 *       ->retry(3, 200)
 *       ->post('/orders', ['sku' => 'A1']);
 *
 *   $response->status();      // всегда настоящий статус от сервера
 *   $response->throw()->json();
 *
 * Объект можно хранить и вызывать get()/post() много раз, в том числе из разных корутин: отправка
 * ничего в нём не меняет. Настройка же (withHeaders() и т.п.) меняет сам объект и возвращает его же.
 */
final class PendingRequest
{
    private const IDEMPOTENT = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS', 'TRACE'];

    private string $baseUrl = '';

    private Headers $headers;

    /** json | form | multipart */
    private string $bodyFormat = 'json';

    private ?string $rawBody = null;

    private ?string $rawContentType = null;

    /** @var list<array{name: string, contents: ?string, path: ?string, filename: ?string, mime: ?string}> */
    private array $attachments = [];

    /** @var array<string, mixed> */
    private array $query = [];

    /** @var array<string, mixed> */
    private array $options;

    private int $tries = 1;

    private int|Closure $retrySleep = 0;

    private ?Closure $retryWhen = null;

    private bool $retryThrow = true;

    private bool|Closure $throw = false;

    private ?Closure $throwCallback = null;

    /** @var Closure */
    private array $before = [];

    /** @var Closure */
    private array $after = [];

    /**
     * @param array{timeout?: float|int, connect_timeout?: float|int, max_redirects?: int, verify?: bool|string, user_agent?: string, max_response_size?: ?int, throw?: bool} $defaults
     */
    public function __construct(private readonly Transport $transport, array $defaults = [])
    {
        $this->headers = new Headers();

        if (($agent = $defaults['user_agent'] ?? null) !== null && $agent !== '') {
            $this->headers = $this->headers->with('User-Agent', (string) $agent);
        }

        $this->throw = (bool) ($defaults['throw'] ?? false);

        unset($defaults['user_agent'], $defaults['throw']);

        $this->options = $defaults;
    }

    // =================================================================== настройка

    public function baseUrl(string $url): static
    {
        $this->baseUrl = $url;

        return $this;
    }

    /** @param array<string, string|int|list<string|int>> $headers Добавляет к существующим. */
    public function withHeaders(array $headers): static
    {
        foreach ($headers as $name => $value) {
            $this->headers = $this->headers->with((string) $name, $value);
        }

        return $this;
    }

    public function withHeader(string $name, string|int $value): static
    {
        $this->headers = $this->headers->with($name, $value);

        return $this;
    }

    /** @param array<string, string|int|list<string|int>> $headers Заменяет все заголовки. */
    public function replaceHeaders(array $headers): static
    {
        $this->headers = new Headers($headers);

        return $this;
    }

    public function withoutHeader(string ...$names): static
    {
        $this->headers = $this->headers->without(...$names);

        return $this;
    }

    public function accept(string $contentType): static
    {
        return $this->withHeader('Accept', $contentType);
    }

    public function acceptJson(): static
    {
        return $this->accept('application/json');
    }

    public function contentType(string $contentType): static
    {
        return $this->withHeader('Content-Type', $contentType);
    }

    public function withUserAgent(string $userAgent): static
    {
        return $this->withHeader('User-Agent', $userAgent);
    }

    public function withToken(string $token, string $type = 'Bearer'): static
    {
        return $this->withHeader('Authorization', trim($type . ' ' . $token));
    }

    public function withBasicAuth(string $username, string $password): static
    {
        return $this->withHeader('Authorization', 'Basic ' . base64_encode($username . ':' . $password));
    }

    public function withDigestAuth(string $username, string $password): static
    {
        $this->options['auth'] = ['digest', $username, $password];

        return $this;
    }

    /** @param array<string, string|int> $cookies */
    public function withCookies(array $cookies): static
    {
        $pairs = [];

        foreach ($cookies as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }

        return $this->withHeader('Cookie', implode('; ', $pairs));
    }

    /** Тело запроса как JSON (по умолчанию). */
    public function asJson(): static
    {
        return $this->bodyFormat('json');
    }

    /** Тело как application/x-www-form-urlencoded. */
    public function asForm(): static
    {
        return $this->bodyFormat('form');
    }

    /** Тело как multipart/form-data. Включается и сам при вызове attach(). */
    public function asMultipart(): static
    {
        return $this->bodyFormat('multipart');
    }

    public function bodyFormat(string $format): static
    {
        if (!in_array($format, ['json', 'form', 'multipart'], true)) {
            throw new InvalidArgumentException("Неизвестный формат тела «{$format}»: json, form или multipart.");
        }

        $this->bodyFormat = $format;
        $this->rawBody = null;

        return $this;
    }

    /** Отправляет строку как есть. Данные, переданные в post()/put(), в этом случае игнорируются. */
    public function withBody(string|Stringable $content, string $contentType = 'application/json'): static
    {
        $this->rawBody = (string) $content;
        $this->rawContentType = $contentType;

        return $this;
    }

    /**
     * Прикрепляет файл или содержимое, запрос уходит как multipart/form-data.
     *
     *   ->attach('avatar', file_get_contents($path), 'me.png')
     *   ->attachFile('avatar', $path)
     */
    public function attach(string $name, string $contents, ?string $filename = null, ?string $mime = null): static
    {
        $this->attachments[] = ['name' => $name, 'contents' => $contents, 'path' => null, 'filename' => $filename, 'mime' => $mime];

        return $this->asMultipart();
    }

    /** Прикрепляет файл с диска: читается cURL-ом потоком, в память целиком не загружается. */
    public function attachFile(string $name, string $path, ?string $filename = null, ?string $mime = null): static
    {
        $this->attachments[] = ['name' => $name, 'contents' => null, 'path' => $path, 'filename' => $filename, 'mime' => $mime];

        return $this->asMultipart();
    }

    /** @param array<string, mixed> $query Добавляется к query-строке каждого запроса. */
    public function withQueryParameters(array $query): static
    {
        $this->query = array_replace($this->query, $query);

        return $this;
    }

    /** Общее время запроса вместе со всеми редиректами, секунды (дробные допустимы). */
    public function timeout(float|int $seconds): static
    {
        return $this->setPositive('timeout', $seconds);
    }

    public function connectTimeout(float|int $seconds): static
    {
        return $this->setPositive('connect_timeout', $seconds);
    }

    public function maxRedirects(int $max): static
    {
        $this->options['max_redirects'] = max(0, $max);

        return $this;
    }

    /** Не ходить по редиректам: 301/302/... возвращаются как есть. */
    public function withoutRedirecting(): static
    {
        return $this->maxRedirects(0);
    }

    /** Не проверять TLS-сертификат. Только для разработки. */
    public function withoutVerifying(): static
    {
        $this->options['verify'] = false;

        return $this;
    }

    /** Свой файл корневых сертификатов (CA bundle). */
    public function withCaBundle(string $path): static
    {
        $this->options['verify'] = $path;

        return $this;
    }

    public function withProxy(string $proxy): static
    {
        $this->options['proxy'] = $proxy;

        return $this;
    }

    /** Не использовать прокси, в том числе из переменных окружения (http_proxy, https_proxy). */
    public function withoutProxy(): static
    {
        $this->options['proxy'] = false;

        return $this;
    }

    /** '1.0', '1.1' или '2'. По умолчанию выбирает cURL. */
    public function withHttpVersion(string $version): static
    {
        $this->options['http_version'] = $version;

        return $this;
    }

    /** Сохранять тело успешного (2xx) ответа в файл. Недокачанный файл удаляется. */
    public function sink(string $path): static
    {
        $this->options['sink'] = $path;

        return $this;
    }

    /** Потолок размера тела в памяти, байты. null снимает ограничение. Тело в `sink()` не ограничивается. */
    public function maxResponseSize(?int $bytes): static
    {
        $this->options['max_response_size'] = $bytes;

        return $this;
    }

    /** Любые другие параметры (verify, cert, ssl_key, decode_content, ...), см. CurlTransport. */
    public function withOptions(array $options): static
    {
        $this->options = array_replace($this->options, $options);

        return $this;
    }

    /**
     * Сырые CURLOPT_*. Защитные параметры (FAILONERROR, FOLLOWLOCATION, колбэки заголовков и тела)
     * переопределить нельзя: от них зависит достоверность статуса.
     *
     * @param array<int, mixed> $options
     */
    public function withCurlOptions(array $options): static
    {
        $this->options['curl'] = ($this->options['curl'] ?? []) + $options;

        return $this;
    }

    /**
     * Повторы при сбое.
     *
     * По умолчанию повторяются: сбои соединения и таймауты, а также 429/5xx/408/425. Неидемпотентные
     * запросы (POST, PATCH) повторяются только при 429 и при сбое до соединения (DNS, отказ),
     * чтобы не создать дубликат. Правило можно заменить своим $when.
     *
     * @param int                                           $times Всего попыток, включая первую.
     * @param int|Closure(int, Throwable): int              $sleepMilliseconds Пауза или функция (попытка, исключение) → мс.
     * @param (Closure(Throwable, PendingRequest): bool)|null $when
     * @param bool                                          $throw Бросать ли исключение, если попытки закончились на 4xx/5xx.
     */
    public function retry(int $times, int|Closure $sleepMilliseconds = 0, ?Closure $when = null, bool $throw = true): static
    {
        $this->tries = max(1, $times);
        $this->retrySleep = $sleepMilliseconds;
        $this->retryWhen = $when;
        $this->retryThrow = $throw;

        return $this;
    }

    /**
     * Любой ответ 4xx/5xx становится исключением RequestException.
     *
     * @param (Closure(Response, RequestException): mixed)|null $callback Вызывается перед броском.
     */
    public function throw(?Closure $callback = null): static
    {
        return $this->throwIf(true, $callback);
    }

    /**
     * @param bool|Closure(Response): bool                       $condition
     * @param (Closure(Response, RequestException): mixed)|null $callback
     */
    public function throwIf(bool|Closure $condition, ?Closure $callback = null): static
    {
        $this->throw = $condition;
        $this->throwCallback = $callback;

        return $this;
    }

    /** @param Closure(PreparedRequest): ?PreparedRequest $callback Может вернуть изменённый запрос. */
    public function beforeSending(Closure $callback): static
    {
        $this->before[] = $callback;

        return $this;
    }

    /** @param Closure(Response): ?Response $callback Может вернуть подменённый ответ. */
    public function afterReceiving(Closure $callback): static
    {
        $this->after[] = $callback;

        return $this;
    }

    // =================================================================== отправка

    /** @param array<string, mixed>|string|null $query */
    public function get(string $url, array|string|null $query = null): Response
    {
        return $this->send('GET', $url, $query);
    }

    /** @param array<string, mixed>|string|null $query */
    public function head(string $url, array|string|null $query = null): Response
    {
        return $this->send('HEAD', $url, $query);
    }

    /** @param array<string, mixed>|string|null $data */
    public function post(string $url, array|string|null $data = null): Response
    {
        return $this->send('POST', $url, $data);
    }

    /** @param array<string, mixed>|string|null $data */
    public function put(string $url, array|string|null $data = null): Response
    {
        return $this->send('PUT', $url, $data);
    }

    /** @param array<string, mixed>|string|null $data */
    public function patch(string $url, array|string|null $data = null): Response
    {
        return $this->send('PATCH', $url, $data);
    }

    /** @param array<string, mixed>|string|null $data */
    public function delete(string $url, array|string|null $data = null): Response
    {
        return $this->send('DELETE', $url, $data);
    }

    /**
     * Для GET и HEAD $data уходит в query-строку, для остальных методов в тело.
     *
     * @param array<string, mixed>|string|null $data
     *
     * @throws ConnectionException  Ответа нет: DNS, соединение, TLS, обрыв, таймаут.
     * @throws RequestException     Ответ 4xx/5xx, если включён `throw()` или `retry()` исчерпан.
     */
    public function send(string $method, string $url, array|string|null $data = null): Response
    {
        $method = strtoupper($method);
        $request = $this->prepare($method, $url, $data);

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->dispatch($request);
            } catch (ConnectionException $e) {
                if ($this->shouldRetry($e, $request, $attempt)) {
                    $this->pause($attempt, $e);

                    continue;
                }

                throw $e;
            }

            if (!$response->failed()) {
                return $response;
            }

            $exception = new RequestException($response);

            if ($this->shouldRetry($exception, $request, $attempt)) {
                $this->pause($attempt, $exception);

                continue;
            }

            if ($this->mustThrow($response)) {
                if ($this->throwCallback !== null) {
                    ($this->throwCallback)($response, $exception);
                }

                throw $exception;
            }

            return $response;
        }
    }

    // =================================================================== внутреннее

    private function dispatch(PreparedRequest $request): Response
    {
        foreach ($this->before as $callback) {
            $request = $callback($request) ?? $request;
        }

        $response = new Response($this->transport->send($request), $request);

        foreach ($this->after as $callback) {
            $response = $callback($response) ?? $response;
        }

        return $response;
    }

    private function mustThrow(Response $response): bool
    {
        if ($this->tries > 1 && $this->retryThrow) {
            return true;
        }

        return $this->throw instanceof Closure ? (bool) ($this->throw)($response) : $this->throw;
    }

    private function shouldRetry(Throwable $e, PreparedRequest $request, int $attempt): bool
    {
        if ($attempt >= $this->tries) {
            return false;
        }

        if ($this->retryWhen !== null) {
            return (bool) ($this->retryWhen)($e, $this);
        }

        $idempotent = in_array($request->method, self::IDEMPOTENT, true);

        if ($e instanceof ConnectionException) {
            return $idempotent || $e->isSafeToRetry();
        }

        if ($e instanceof RequestException) {
            $status = $e->response->status();

            return $status === 429 || ($idempotent && ($status >= 500 || $status === 408 || $status === 425));
        }

        return false;
    }

    private function pause(int $attempt, Throwable $e): void
    {
        $milliseconds = $this->retrySleep instanceof Closure ? ($this->retrySleep)($attempt, $e) : $this->retrySleep;

        if ($milliseconds > 0) {
            # Под Swoole с хуком HOOK_SLEEP корутина засыпает, не блокируя воркер.
            usleep((int) $milliseconds * 1000);
        }
    }

    /** @param array<string, mixed>|string|null $data */
    private function prepare(string $method, string $url, array|string|null $data): PreparedRequest
    {
        $url = Url::withQuery(Url::join($this->baseUrl, $url), $this->query);
        $headers = $this->headers;
        $body = null;

        if ($method === 'GET' || $method === 'HEAD') {
            if ($data !== null && $data !== [] && $data !== '') {
                $url = Url::withQuery($url, $data);
            }
        } else {
            [$body, $headers] = $this->makeBody($data, $headers);
        }

        $options = $this->options;

        return new PreparedRequest($method, $url, $headers, $body, $options);
    }

    /**
     * @param array<string, mixed>|string|null $data
     * @return array{0: string|MultipartBody|null, 1: Headers}
     */
    private function makeBody(array|string|null $data, Headers $headers): array
    {
        if ($this->rawBody !== null) {
            return [$this->rawBody, $headers->has('Content-Type') ? $headers : $headers->with('Content-Type', (string) $this->rawContentType)];
        }

        if ($this->bodyFormat === 'multipart' || $this->attachments !== []) {
            if (is_string($data)) {
                throw new InvalidArgumentException('Для multipart данные должны быть массивом полей, а не строкой.');
            }

            # Content-Type с boundary выставит cURL; чужой заголовок без boundary сломал бы запрос.
            return [new MultipartBody(MultipartBody::flatten($data ?? []), $this->attachments), $headers->without('Content-Type')];
        }

        if ($data === null) {
            return [null, $headers];
        }

        if (is_string($data)) {
            return [$data, $headers->has('Content-Type') ? $headers : $headers->with('Content-Type', $this->bodyFormat === 'form' ? 'application/x-www-form-urlencoded' : 'application/json')];
        }

        if ($this->bodyFormat === 'form') {
            return [http_build_query($data), $headers->has('Content-Type') ? $headers : $headers->with('Content-Type', 'application/x-www-form-urlencoded')];
        }

        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        return [$json, $headers->has('Content-Type') ? $headers : $headers->with('Content-Type', 'application/json')];
    }

    private function setPositive(string $key, float|int $seconds): static
    {
        if ($seconds < 0) {
            throw new InvalidArgumentException("Параметр {$key} не может быть отрицательным.");
        }

        $this->options[$key] = (float) $seconds;

        return $this;
    }
}
