<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client;

use InvalidArgumentException;
use Neo\Network\Http\Client\Support\Headers;
use Neo\Network\Http\Client\Support\MultipartBody;
use Neo\Network\Http\Client\Support\Url;

/**
 * Готовый к отправке запрос: всё уже собрано и проверено, транспорту остаётся только отправить.
 * Неизменяемый, поэтому его безопасно хранить, повторять (retry) и передавать между корутинами.
 */
final class PreparedRequest
{
    /**
     * @param string                    $method  Глагол в верхнем регистре.
     * @param string                    $url     Абсолютный http(s)-адрес вместе с query.
     * @param string|MultipartBody|null $body
     * @param array<string, mixed>      $options См. PendingRequest (timeout, max_redirects, verify, sink, ...).
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly Headers $headers,
        public readonly string|MultipartBody|null $body = null,
        public readonly array $options = [],
    ) {
        if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Z-]+$/", $method) !== 1) {
            throw new InvalidArgumentException("Недопустимый HTTP-метод: «{$method}».");
        }

        Url::assertValid($url);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function url(): string
    {
        return $this->url;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers->get($name, $default);
    }

    public function hasHeader(string $name): bool
    {
        return $this->headers->has($name);
    }

    /** Тело запроса строкой (для multipart пусто: оно собирается внутри cURL). */
    public function body(): string
    {
        return is_string($this->body) ? $this->body : '';
    }

    public function isJson(): bool
    {
        return str_contains(strtolower((string) $this->header('Content-Type')), 'json');
    }

    public function isMultipart(): bool
    {
        return $this->body instanceof MultipartBody;
    }

    /**
     * Данные запроса массивом: JSON-тело, форма или поля multipart. Удобно в `Http::assertSent()`.
     *
     * @return array<array-key, mixed>
     */
    public function data(): array
    {
        if ($this->body instanceof MultipartBody) {
            return $this->body->fields;
        }

        if ($this->body === null || $this->body === '') {
            return [];
        }

        if ($this->isJson()) {
            $decoded = json_decode($this->body, true);

            return is_array($decoded) ? $decoded : [];
        }

        parse_str($this->body, $parsed);

        return $parsed;
    }

    public function withUrl(string $url): self
    {
        return new self($this->method, $url, $this->headers, $this->body, $this->options);
    }

    public function withMethod(string $method): self
    {
        return new self(strtoupper($method), $this->url, $this->headers, $this->body, $this->options);
    }

    public function withHeaders(Headers $headers): self
    {
        return new self($this->method, $this->url, $headers, $this->body, $this->options);
    }

    public function withBody(string|MultipartBody|null $body): self
    {
        return new self($this->method, $this->url, $this->headers, $body, $this->options);
    }

    public function withOptions(array $options): self
    {
        return new self($this->method, $this->url, $this->headers, $this->body, array_replace($this->options, $options));
    }
}
