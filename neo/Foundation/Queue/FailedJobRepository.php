<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Query\Builder;
use Throwable;

/**
 * Упавшие задачи (после исчерпания попыток). Таблица `failed_jobs`: остаётся в БД приложения
 * независимо от того, где живёт сама очередь (БД или брокер).
 */
final class FailedJobRepository
{
    /** @param array<string, mixed> $config table, connection */
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly array $config = [],
    ) {}

    public function log(string $connection, string $queue, string $payload, Throwable $e): void
    {
        $uuid = null;

        try {
            $uuid = Payload::decode($payload)['uuid'] ?? null;
        } catch (Throwable) {
            // Битый payload тоже сохраняем, чтобы его можно было разобрать руками.
        }

        $this->table()->insert([
            'uuid' => is_string($uuid) ? $uuid : bin2hex(random_bytes(16)),
            'connection' => $connection,
            'queue' => $queue,
            'payload' => $payload,
            'exception' => $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString(),
            'failed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return array_values($this->table()->orderByDesc('id')->get());
    }

    /** Ищет по числовому id или по uuid. @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return ctype_digit($id)
            ? $this->table()->where('id', (int) $id)->first()
            : $this->table()->where('uuid', $id)->first();
    }

    public function forget(string $id): bool
    {
        $query = ctype_digit($id)
            ? $this->table()->where('id', (int) $id)
            : $this->table()->where('uuid', $id);

        return $query->delete() > 0;
    }

    public function flush(): int
    {
        return $this->table()->delete();
    }

    public function count(): int
    {
        return $this->table()->count();
    }

    private function table(): Builder
    {
        return $this->db
            ->connection($this->config['connection'] ?? null)
            ->table((string) ($this->config['table'] ?? 'failed_jobs'));
    }
}
