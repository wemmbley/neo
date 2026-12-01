<?php

declare(strict_types=1);

namespace Neo\Information\Search\Query;

use Neo\Information\Search\Exceptions\SearchException;
use Neo\Information\Search\Managers\SearchManager;

/**
 * Построитель поискового запроса.
 *
 *     $result = Search::query('posts', $request->input('q'))
 *         ->lang('ru')                          // по умолчанию: текущий язык интерфейса
 *         ->boost(['title' => 10])              // веса полей на этот запрос
 *         ->and()                               // все слова обязательны (по умолчанию достаточно любого)
 *         ->limit(20)->offset(40)
 *         ->get();
 */
final class SearchQuery
{
    /** @var list<string> */
    private array $languages = [];

    /** @var array<string, float> */
    private array $boosts = [];

    private ?string $operator = null;

    private int $limit = 10;

    private int $offset = 0;

    private ?int $ttl = null;

    private bool $cached = true;

    public function __construct(
        private readonly SearchManager $manager,
        public readonly string $index,
        public readonly string $text,
    ) {}

    /**
     * Языки, в которых ищем: `lang('ru')`, `lang('ru', 'uk')`, `lang('*')` (все языки с зарегистрированным стеммером).
     * Без вызова используется текущий язык интерфейса.
     */
    public function lang(string|array ...$languages): static
    {
        $this->languages = array_values(array_filter(array_merge(...array_map(
            static fn (string|array $l): array => (array) $l,
            $languages,
        ))));

        return $this;
    }

    /**
     * Веса полей для этого запроса поверх весов индекса. Вес 0 отключает поле.
     *
     * @param array<string, int|float> $weights
     */
    public function boost(array $weights): static
    {
        foreach ($weights as $field => $weight) {
            $this->boosts[(string) $field] = (float) $weight;
        }

        return $this;
    }

    /**
     * Все слова запроса обязательны.
     */
    public function and(): static
    {
        $this->operator = 'and';

        return $this;
    }

    /**
     * Достаточно любого слова: чем больше слов совпало, тем выше документ.
     */
    public function or(): static
    {
        $this->operator = 'or';

        return $this;
    }

    public function limit(int $limit): static
    {
        if ($limit < 1) {
            throw new SearchException('limit должен быть не меньше 1.');
        }

        $this->limit = $limit;

        return $this;
    }

    public function offset(int $offset): static
    {
        $this->offset = max(0, $offset);

        return $this;
    }

    /**
     * Страница результатов (с 1).
     */
    public function page(int $page, int $perPage = 10): static
    {
        return $this->limit($perPage)->offset((max(1, $page) - 1) * $perPage);
    }

    /**
     * Кэшировать результат этого запроса на указанное число секунд (вместо значения из конфига).
     */
    public function cache(int $seconds): static
    {
        $this->ttl = $seconds;
        $this->cached = true;

        return $this;
    }

    public function withoutCache(): static
    {
        $this->cached = false;

        return $this;
    }

    public function get(): SearchResult
    {
        return $this->manager->execute($this);
    }

    /** @return list<string> */
    public function languages(): array
    {
        return $this->languages;
    }

    /** @return array<string, float> */
    public function boosts(): array
    {
        return $this->boosts;
    }

    public function operator(): ?string
    {
        return $this->operator;
    }

    public function limitValue(): int
    {
        return $this->limit;
    }

    public function offsetValue(): int
    {
        return $this->offset;
    }

    public function ttl(): ?int
    {
        return $this->ttl;
    }

    public function isCached(): bool
    {
        return $this->cached;
    }
}
