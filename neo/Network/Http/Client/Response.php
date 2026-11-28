<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client;

use ArrayAccess;
use Closure;
use JsonException;
use LogicException;
use Neo\Information\Collection\Collection;
use Neo\Network\Http\Client\Exceptions\RequestException;
use Stringable;

/**
 * Ответ сервера. Статус здесь это ровно тот статус, который транспорт проверил (см. CurlTransport):
 * всегда 200–599, никаких «0» и «по умолчанию 200».
 *
 * @implements ArrayAccess<string, mixed>
 */
final class Response implements ArrayAccess, Stringable
{
    private const REASONS = [
        200 => 'OK', 201 => 'Created', 202 => 'Accepted', 204 => 'No Content', 206 => 'Partial Content',
        301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other', 304 => 'Not Modified',
        307 => 'Temporary Redirect', 308 => 'Permanent Redirect',
        400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 406 => 'Not Acceptable', 408 => 'Request Timeout', 409 => 'Conflict',
        410 => 'Gone', 413 => 'Content Too Large', 415 => 'Unsupported Media Type', 418 => "I'm a teapot",
        422 => 'Unprocessable Content', 429 => 'Too Many Requests',
        500 => 'Internal Server Error', 501 => 'Not Implemented', 502 => 'Bad Gateway',
        503 => 'Service Unavailable', 504 => 'Gateway Timeout',
    ];

    private mixed $decoded = null;

    private bool $isDecoded = false;

    public function __construct(
        private readonly RawResponse $raw,
        private readonly PreparedRequest $request,
    ) {}

    // ------------------------------------------------------------------ данные

    public function status(): int
    {
        return $this->raw->status;
    }

    /** Текст статуса. HTTP/2 его не передаёт, тогда берётся стандартный. */
    public function reason(): string
    {
        return $this->raw->reason !== '' ? $this->raw->reason : (self::REASONS[$this->raw->status] ?? '');
    }

    /** Версия протокола: «1.1», «2». */
    public function version(): string
    {
        return $this->raw->version;
    }

    public function body(): string
    {
        return $this->raw->body;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->raw->headers->get($name, $default);
    }

    /** @return list<string> Все значения заголовка (нужно для Set-Cookie). */
    public function headerValues(string $name): array
    {
        return $this->raw->headers->all($name);
    }

    public function hasHeader(string $name): bool
    {
        return $this->raw->headers->has($name);
    }

    /** @return array<string, list<string>> */
    public function headers(): array
    {
        return $this->raw->headers->toArray();
    }

    /** Адрес, с которого получен ответ (после редиректов). */
    public function effectiveUri(): string
    {
        return $this->raw->effectiveUrl;
    }

    /** @return list<array{url: string, status: int, location: string}> */
    public function redirects(): array
    {
        return $this->raw->redirects;
    }

    /** Метрики cURL: total_time, connect_time, primary_ip, size_download, redirect_count и другие. */
    public function stats(): array
    {
        return $this->raw->stats;
    }

    public function request(): PreparedRequest
    {
        return $this->request;
    }

    /** Путь файла, если тело сохранено через `sink()`. */
    public function sinkPath(): ?string
    {
        return $this->raw->sink;
    }

    // ------------------------------------------------------------------ JSON

    /**
     * Тело как JSON. Для пустого или некорректного тела возвращает $default (как в Laravel).
     * Нужна строгость: используйте jsonOrFail().
     */
    public function json(?string $key = null, mixed $default = null): mixed
    {
        if (!$this->isDecoded) {
            $this->decoded = json_decode($this->raw->body, true);
            $this->isDecoded = true;
        }

        return $this->pick($this->decoded, $key, $default);
    }

    /** @throws JsonException Если тело не JSON. */
    public function jsonOrFail(?string $key = null, mixed $default = null): mixed
    {
        return $this->pick(json_decode($this->raw->body, true, 512, JSON_THROW_ON_ERROR), $key, $default);
    }

    public function object(): mixed
    {
        return json_decode($this->raw->body, false);
    }

    public function collect(?string $key = null): Collection
    {
        $value = $this->json($key);

        return new Collection(is_array($value) ? $value : ($value === null ? [] : [$value]));
    }

    private function pick(mixed $data, ?string $key, mixed $default): mixed
    {
        if ($key === null) {
            return $data ?? $default;
        }

        foreach (explode('.', $key) as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return $default;
            }

            $data = $data[$segment];
        }

        return $data;
    }

    // ------------------------------------------------------------------ классы статусов

    public function ok(): bool
    {
        return $this->status() === 200;
    }

    /** 2xx. */
    public function successful(): bool
    {
        return $this->status() >= 200 && $this->status() < 300;
    }

    /** 3xx (приходит, только если редиректы выключены или у ответа нет Location). */
    public function redirect(): bool
    {
        return $this->status() >= 300 && $this->status() < 400;
    }

    /** 4xx или 5xx. */
    public function failed(): bool
    {
        return $this->status() >= 400;
    }

    public function clientError(): bool
    {
        return $this->status() >= 400 && $this->status() < 500;
    }

    public function serverError(): bool
    {
        return $this->status() >= 500;
    }

    public function created(): bool
    {
        return $this->status() === 201;
    }

    public function accepted(): bool
    {
        return $this->status() === 202;
    }

    public function noContent(): bool
    {
        return $this->status() === 204;
    }

    public function badRequest(): bool
    {
        return $this->status() === 400;
    }

    public function unauthorized(): bool
    {
        return $this->status() === 401;
    }

    public function forbidden(): bool
    {
        return $this->status() === 403;
    }

    public function notFound(): bool
    {
        return $this->status() === 404;
    }

    public function conflict(): bool
    {
        return $this->status() === 409;
    }

    public function unprocessable(): bool
    {
        return $this->status() === 422;
    }

    public function tooManyRequests(): bool
    {
        return $this->status() === 429;
    }

    // ------------------------------------------------------------------ исключения

    /** Исключение для 4xx/5xx или null, если ответ не ошибочный. */
    public function toException(): ?RequestException
    {
        return $this->failed() ? new RequestException($this) : null;
    }

    /**
     * Бросает RequestException, если статус 4xx/5xx. Колбэк получает ($response, $exception) до броска.
     *
     * @throws RequestException
     */
    public function throw(?Closure $callback = null): static
    {
        $exception = $this->toException();

        if ($exception === null) {
            return $this;
        }

        if ($callback !== null) {
            $callback($this, $exception);
        }

        throw $exception;
    }

    /**
     * Бросает исключение для 4xx/5xx, только если условие верно.
     *
     * @param bool|Closure(Response): bool $condition
     */
    public function throwIf(bool|Closure $condition): static
    {
        return ($condition instanceof Closure ? $condition($this) : $condition) ? $this->throw() : $this;
    }

    /** @param bool|Closure(Response): bool $condition */
    public function throwUnless(bool|Closure $condition): static
    {
        return ($condition instanceof Closure ? $condition($this) : $condition) ? $this : $this->throw();
    }

    /**
     * Строгая проверка: бросает RequestException, если статус не из списка, даже когда он «успешный».
     * Годится для API, где ожидается ровно 201, а 200 считается ошибкой контракта.
     *
     * @throws RequestException
     */
    public function throwUnlessStatus(int ...$statuses): static
    {
        if (in_array($this->status(), $statuses, true)) {
            return $this;
        }

        throw new RequestException($this);
    }

    /** @param Closure(Response): mixed $callback Вызывается только для 4xx/5xx. */
    public function onError(Closure $callback): static
    {
        if ($this->failed()) {
            $callback($this);
        }

        return $this;
    }

    // ------------------------------------------------------------------ ArrayAccess, строка

    public function offsetExists(mixed $offset): bool
    {
        return $this->json((string) $offset) !== null;
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->json((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new LogicException('Response неизменяем.');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new LogicException('Response неизменяем.');
    }

    public function __toString(): string
    {
        return $this->raw->body;
    }
}
