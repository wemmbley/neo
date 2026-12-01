<?php

declare(strict_types=1);

namespace Neo\Information\Search\Query;

/**
 * Результат поиска. Содержит только ключи записей: сами записи (модели) загружаете вы,
 * например `Post::query()->whereIn('id', $result->keys())`, и сортируете в порядке $result->keys().
 */
final readonly class SearchResult
{
    /**
     * @param list<Hit> $hits найденное на запрошенной странице, от более релевантного к менее
     * @param int $total сколько всего документов подошло (без учёта limit/offset)
     */
    public function __construct(
        public array $hits = [],
        public int $total = 0,
    ) {}

    public static function empty(): self
    {
        return new self();
    }

    /**
     * Ключи записей в порядке релевантности. Запись с несколькими языками встречается один раз.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_values(array_unique(array_map(static fn (Hit $hit): string => $hit->key, $this->hits)));
    }

    public function isEmpty(): bool
    {
        return $this->hits === [];
    }

    /**
     * @return array{total: int, hits: list<array{0: string, 1: string, 2: float}>}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'hits' => array_map(static fn (Hit $h): array => [$h->key, $h->language, $h->score], $this->hits),
        ];
    }

    /**
     * @param array{total?: int, hits?: list<array{0: string, 1: string, 2: float}>} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_map(static fn (array $h): Hit => new Hit((string) $h[0], (string) $h[1], (float) $h[2]), $data['hits'] ?? []),
            (int) ($data['total'] ?? 0),
        );
    }
}
