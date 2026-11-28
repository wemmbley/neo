<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Testing;

use InvalidArgumentException;

/** Заготовка ответа для `Http::fake()`. Создаётся через `Http::response()`. */
final class FakeResponse
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        public readonly array $headers = [],
    ) {
        # Тот же контракт, что у настоящего транспорта: итоговый статус бывает только 200–599.
        if ($status < 200 || $status > 599) {
            throw new InvalidArgumentException("Статус итогового ответа должен быть 200–599, получено {$status}.");
        }
    }
}
