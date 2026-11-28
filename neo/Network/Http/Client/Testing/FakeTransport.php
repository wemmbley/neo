<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Testing;

use Closure;
use Neo\Network\Http\Client\Exceptions\StrayRequestException;
use Neo\Network\Http\Client\PreparedRequest;
use Neo\Network\Http\Client\RawResponse;
use Neo\Network\Http\Client\Response;
use Neo\Network\Http\Client\Support\Headers;
use Neo\Network\Http\Client\Transport\Transport;
use Throwable;

/**
 * Транспорт для тестов: отвечает заготовками, запоминает запросы. Сеть не трогает,
 * если запрос не совпал ни с одной заглушкой и не включён `preventStrayRequests()`.
 */
final class FakeTransport implements Transport
{
    /** @var list<array{0: string, 1: mixed}> pattern => handler */
    private array $stubs = [];

    /** @var list<array{0: PreparedRequest, 1: Response}> */
    private array $recorded = [];

    private bool $preventStray = false;

    public function __construct(private readonly Transport $fallback) {}

    public function stub(string $pattern, mixed $handler): void
    {
        $this->stubs[] = [$pattern, $handler];
    }

    public function preventStrayRequests(bool $prevent): void
    {
        $this->preventStray = $prevent;
    }

    /** @return list<array{0: PreparedRequest, 1: Response}> */
    public function recorded(): array
    {
        return $this->recorded;
    }

    public function send(PreparedRequest $request): RawResponse
    {
        $raw = null;

        foreach ($this->stubs as [$pattern, $handler]) {
            if (!self::matches($pattern, $request->url)) {
                continue;
            }

            $result = $this->resolve($handler, $request);

            if ($result === null) {
                continue;
            }

            if ($result instanceof Throwable) {
                throw $result;
            }

            $raw = new RawResponse(
                $result->status,
                '',
                '1.1',
                Headers::fromWire($result->headers),
                $result->body,
                $request->url,
            );

            break;
        }

        if ($raw === null) {
            if ($this->preventStray) {
                throw new StrayRequestException("Запрос {$request->method} {$request->url} не совпал ни с одной заглушкой Http::fake().");
            }

            $raw = $this->fallback->send($request);
        }

        $this->recorded[] = [$request, new Response($raw, $request)];

        return $raw;
    }

    private function resolve(mixed $handler, PreparedRequest $request): FakeResponse|Throwable|null
    {
        if ($handler instanceof Closure) {
            $handler = $handler($request);
        }

        return match (true) {
            $handler === null, $handler instanceof FakeResponse, $handler instanceof Throwable => $handler,
            $handler instanceof ResponseSequence => $handler->next(),
            is_int($handler) => new FakeResponse('', $handler),
            is_string($handler) || is_array($handler) => ResponseSequence::make($handler, 200, []),
            default => throw new \InvalidArgumentException('Заглушка Http::fake() должна быть ответом, очередью, строкой, массивом, статусом или замыканием.'),
        };
    }

    /** Шаблон с `*`. Без `*` в начале адрес ищется в любом месте: `github.com/*` подходит для `https://github.com/x`. */
    private static function matches(string $pattern, string $url): bool
    {
        if ($pattern === '*') {
            return true;
        }

        if ($pattern[0] !== '*') {
            $pattern = '*' . $pattern;
        }

        return preg_match('#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#su', $url) === 1;
    }
}
