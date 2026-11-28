<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Testing;

use OutOfBoundsException;
use Throwable;

/**
 * Очередь ответов: каждый запрос получает следующий. Создаётся через `Http::sequence()`.
 *
 *   Http::fake(['api.test/*' => Http::sequence()->push('', 503)->push(['ok' => true])]);
 */
final class ResponseSequence
{
    /** @var list<FakeResponse|Throwable> */
    private array $queue = [];

    private FakeResponse|Throwable|null $whenEmpty = null;

    /** @param array<array-key, mixed>|string|null $body Массив превращается в JSON. */
    public function push(array|string|null $body = '', int $status = 200, array $headers = []): static
    {
        $this->queue[] = self::make($body, $status, $headers);

        return $this;
    }

    public function pushStatus(int $status, array $headers = []): static
    {
        return $this->push('', $status, $headers);
    }

    /** Следующий запрос завершится исключением (например, ConnectionException). */
    public function pushThrowable(Throwable $e): static
    {
        $this->queue[] = $e;

        return $this;
    }

    /** Что отвечать, когда очередь кончилась. По умолчанию это ошибка в тесте. */
    public function whenEmpty(FakeResponse|Throwable $fallback): static
    {
        $this->whenEmpty = $fallback;

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->queue === [];
    }

    public function next(): FakeResponse|Throwable
    {
        if ($this->queue !== []) {
            return array_shift($this->queue);
        }

        return $this->whenEmpty ?? throw new OutOfBoundsException('Очередь Http::sequence() пуста: ответов меньше, чем запросов.');
    }

    /** @param array<array-key, mixed>|string|null $body */
    public static function make(array|string|null $body, int $status, array $headers): FakeResponse
    {
        if (is_array($body)) {
            $body = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers += ['Content-Type' => 'application/json'];
        }

        return new FakeResponse((string) $body, $status, $headers);
    }
}
