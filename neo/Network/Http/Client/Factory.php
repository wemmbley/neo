<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client;

use AssertionError;
use Closure;
use LogicException;
use Neo\Network\Http\Client\Exceptions\HttpClientException;
use Neo\Network\Http\Client\Testing\FakeResponse;
use Neo\Network\Http\Client\Testing\FakeTransport;
use Neo\Network\Http\Client\Testing\ResponseSequence;
use Neo\Network\Http\Client\Transport\Transport;

/**
 * Фабрика запросов: то, что стоит за фасадом `Http::`. Каждый вызов `Http::get()`, `Http::withToken()` и т.д.
 * создаёт новый PendingRequest, поэтому общих изменяемых данных между запросами и корутинами нет.
 * Единственное состояние это режим `fake()` для тестов.
 *
 * @mixin PendingRequest
 */
final class Factory
{
    private ?FakeTransport $fake = null;

    /**
     * @param array<string, mixed>                                            $defaults   Настройки из config/http_client.
     * @param (Closure(array<array-key, Closure>): array<array-key, mixed>)|null $concurrent Выполняет задачи одновременно (AsyncIO::all).
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly array $defaults = [],
        private readonly ?Closure $concurrent = null,
    ) {}

    /** Новый построитель запроса. */
    public function request(): PendingRequest
    {
        return new PendingRequest($this->fake ?? $this->transport, $this->defaults);
    }

    /** Любой метод PendingRequest: `Http::acceptJson()->get(...)`. */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->request()->{$method}(...$arguments);
    }

    /**
     * Выполняет запросы одновременно (в Swoole это корутины; в обычном PHP по очереди) и возвращает
     * результаты с теми же ключами. Сбой одного запроса не отменяет остальные: на его месте лежит
     * исключение (ConnectionException, RequestException), а не ответ.
     *
     *   [$a, $b] = Http::pool([
     *       fn (PendingRequest $http) => $http->get('https://a.test'),
     *       fn (PendingRequest $http) => $http->get('https://b.test'),
     *   ]);
     *
     * @param Closure $requests
     * @return array<array-key, Response|HttpClientException>
     */
    public function pool(array $requests): array
    {
        $tasks = [];

        foreach ($requests as $key => $build) {
            $tasks[$key] = function () use ($build): Response|HttpClientException {
                try {
                    return $build($this->request());
                } catch (HttpClientException $e) {
                    return $e;
                }
            };
        }

        return $this->concurrent !== null
            ? ($this->concurrent)($tasks)
            : array_map(static fn (Closure $task): mixed => $task(), $tasks);
    }

    // =================================================================== тесты

    /**
     * Подменяет сеть заглушками. Без аргументов любой запрос получает пустой 200.
     *
     *   Http::fake([
     *       'api.test/users/*' => Http::response(['id' => 1]),
     *       'api.test/boom'    => Http::response('', 500),
     *       '*'                => Http::response('', 404),
     *   ]);
     *
     * Запрос, не подошедший ни под один шаблон, уйдёт в сеть (или упадёт, если включён preventStrayRequests()).
     *
     * @param array<array-key, mixed>|Closure|null $stubs шаблон (с `*`) => ответ | очередь | замыкание | исключение.
     */
    public function fake(array|Closure|null $stubs = null): static
    {
        $this->fake ??= new FakeTransport($this->transport);

        if ($stubs === null) {
            $stubs = ['*' => $this->response()];
        } elseif ($stubs instanceof Closure) {
            $stubs = ['*' => $stubs];
        }

        foreach ($stubs as $pattern => $handler) {
            $this->fake->stub(is_int($pattern) ? '*' : $pattern, $handler);
        }

        return $this;
    }

    /** Возвращает настоящую сеть. */
    public function stopFaking(): static
    {
        $this->fake = null;

        return $this;
    }

    /** @param array<array-key, mixed>|string|null $body Массив превращается в JSON. */
    public function response(array|string|null $body = '', int $status = 200, array $headers = []): FakeResponse
    {
        return ResponseSequence::make($body, $status, $headers);
    }

    public function sequence(): ResponseSequence
    {
        return new ResponseSequence();
    }

    /** С этого момента запрос, не совпавший с заглушкой, бросает StrayRequestException. */
    public function preventStrayRequests(bool $prevent = true): static
    {
        $this->fake ??= new FakeTransport($this->transport);
        $this->fake->preventStrayRequests($prevent);

        return $this;
    }

    /**
     * Отправленные в режиме fake запросы.
     *
     * @param (Closure(PreparedRequest, Response): bool)|null $filter
     * @return list<array{0: PreparedRequest, 1: Response}>
     */
    public function recorded(?Closure $filter = null): array
    {
        $all = $this->requireFake()->recorded();

        return $filter === null ? $all : array_values(array_filter($all, static fn (array $pair): bool => (bool) $filter($pair[0], $pair[1])));
    }

    /** @param (Closure(PreparedRequest, Response): bool)|null $callback */
    public function assertSent(?Closure $callback = null): void
    {
        if ($this->recorded($callback) === []) {
            throw new AssertionError('Ожидался хотя бы один запрос, подходящий под условие, но таких не было.');
        }
    }

    /** @param (Closure(PreparedRequest, Response): bool)|null $callback */
    public function assertNotSent(?Closure $callback = null): void
    {
        if ($this->recorded($callback) !== []) {
            throw new AssertionError('Запрос, подходящий под условие, не должен был отправляться, но был.');
        }
    }

    public function assertNothingSent(): void
    {
        $count = count($this->requireFake()->recorded());

        if ($count !== 0) {
            throw new AssertionError("Не должно было быть запросов, отправлено: {$count}.");
        }
    }

    public function assertSentCount(int $count): void
    {
        $actual = count($this->requireFake()->recorded());

        if ($actual !== $count) {
            throw new AssertionError("Ожидалось запросов: {$count}, отправлено: {$actual}.");
        }
    }

    private function requireFake(): FakeTransport
    {
        return $this->fake ?? throw new LogicException('Сначала вызовите Http::fake().');
    }
}
