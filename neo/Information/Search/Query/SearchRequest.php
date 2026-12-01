<?php

declare(strict_types=1);

namespace Neo\Information\Search\Query;

use Neo\Information\Search\Index\IndexSettings;

/**
 * Готовый к выполнению запрос: все умолчания уже подставлены (язык, веса, оператор).
 * Строится из SearchQuery менеджером, Searcher только исполняет.
 */
final readonly class SearchRequest
{
    /**
     * @param list<string> $languages нормализованные коды языков, в которых ищем
     * @param array<string, float> $boosts итоговые веса полей (0 отключает поле)
     * @param 'or'|'and' $operator
     * @param int|null $cacheTtl секунды; null отключает кэш для этого запроса
     */
    public function __construct(
        public IndexSettings $settings,
        public string $text,
        public array $languages,
        public array $boosts,
        public string $operator,
        public int $limit,
        public int $offset,
        public ?int $cacheTtl,
    ) {}
}
