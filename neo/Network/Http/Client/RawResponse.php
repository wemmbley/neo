<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client;

use Neo\Network\Http\Client\Support\Headers;

/**
 * Ответ так, как его вернул транспорт: проверенный статус, заголовки и тело.
 * Транспорт отдаёт сюда только то, в чём уверен, поэтому `status` всегда в диапазоне 200–599.
 */
final class RawResponse
{
    /**
     * @param list<array{url: string, status: int, location: string}> $redirects Пройденные редиректы.
     * @param array<string, mixed>                                    $stats     Метрики транспорта (время, IP, ...).
     * @param string|null                                             $sink      Путь файла, если тело записано туда.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $reason,
        public readonly string $version,
        public readonly Headers $headers,
        public readonly string $body,
        public readonly string $effectiveUrl,
        public readonly array $redirects = [],
        public readonly array $stats = [],
        public readonly ?string $sink = null,
    ) {}
}
