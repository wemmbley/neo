<?php

declare(strict_types=1);

namespace Neo\Information\Search\Query;

use Neo\Information\Cache\Contracts\CacheStoreContract;
use Neo\Information\Persistence\Database\Connection;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Synonyms\SynonymMap;

/**
 * Поиск и ранжирование.
 *
 * Оценка документа это BM25F: BM25 с весами полей. Частота слова считается по всем полям сразу,
 * каждое со своим весом и со своей нормализацией по длине:
 *
 *     tf'  = Σ по полям  вес_поля × tf / (1 − b + b × длина_поля / средняя_длина_поля)
 *     оценка слова = idf × tf' / (k1 + tf')
 *
 * Поэтому слово в заголовке (вес 5) весит больше, чем то же слово в тексте (вес 1), а в коротком поле
 * совпадение значит больше, чем в длинном. Веса задаются в настройках индекса и переопределяются
 * в запросе: `->boost(['title' => 10])`.
 *
 * Слово запроса вместе с синонимами считается одним термином (как SynonymQuery в Lucene): частоты вариантов
 * суммируются, синонимы с меньшим весом (`synonym_weight`), а редкость (idf) берётся по документам, где
 * есть хоть один вариант. Поэтому редкий синоним не обгоняет само слово, а документ, где есть и «машина»,
 * и «автомобиль», не получает двойной оценки: частота насыщается через k1, как у любого слова.
 *
 * Версия индекса входит в ключ кэша результатов: любая запись в индекс делает старые результаты недействительными.
 *
 * Предел: все словоформы слов запроса загружаются в память и считаются в PHP. Это комфортно до сотен тысяч
 * документов; на очень больших индексах понадобится внешний движок.
 */
final class Searcher
{
    private const int TERM_CHUNK = 400;

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly Analyzer $analyzer,
        private readonly ?string $connection = null,
    ) {}

    public function search(
        SearchRequest $request,
        SynonymMap $synonyms,
        float $synonymWeight,
        ?CacheStoreContract $cache,
    ): SearchResult {
        $db = $this->db->connection($this->connection);

        $index = $db->selectOne(
            'select id, version from ' . $db->withPrefix('search_indexes') . ' where name = ?',
            [$request->settings->name],
        );

        if ($index === null) {
            return SearchResult::empty();
        }

        $key = null;

        if ($cache !== null && $request->cacheTtl !== null) {
            $key = 'search.q.' . md5(json_encode([
                $request->settings->name, (int) $index['version'], $request->text, $request->languages,
                $request->boosts, $request->operator, $request->limit, $request->offset,
                $request->settings->k1, $request->settings->b, $synonymWeight, $synonyms->fingerprint,
                $this->analyzer->stemmers()->signature(),
            ], JSON_THROW_ON_ERROR));

            $cached = $cache->get($key);

            if (is_array($cached)) {
                return SearchResult::fromArray($cached);
            }
        }

        $result = $this->run($db, (int) $index['id'], $request, $synonyms, $synonymWeight);

        if ($key !== null) {
            $cache->put($key, $result->toArray(), $request->cacheTtl);
        }

        return $result;
    }

    private function run(
        Connection $db,
        int $indexId,
        SearchRequest $request,
        SynonymMap $synonyms,
        float $synonymWeight,
    ): SearchResult {
        $groups = $this->groups($request, $synonyms, $synonymWeight);

        if ($groups === []) {
            return SearchResult::empty();
        }

        $terms = [];

        foreach ($groups as $group) {
            foreach (array_keys($group) as $term) {
                $terms[$term] = true;
            }
        }

        [$docCount, $averages] = $this->statistics($db, $indexId, $request->languages);
        $postings = $this->postings($db, $indexId, array_keys($terms));

        $k1 = $request->settings->k1;
        $b = $request->settings->b;

        $scores = [];
        $matched = [];

        foreach ($groups as $group) {
            # Слово запроса вместе с синонимами считается ОДНИМ термином: частоты вариантов суммируются
            # (с весами), df это число документов, где есть хотя бы один вариант. Поэтому редкий синоним
            # не обгоняет само слово и документ с обоими словами не получает двойной оценки.
            $frequencies = [];
            $languages = [];

            foreach ($group as $term => $weight) {
                $language = substr((string) $term, 0, (int) strpos((string) $term, ':'));
                $languages[$language] = true;

                foreach ($postings[$term] ?? [] as $docId => $fields) {
                    $tf = 0.0;

                    foreach ($fields as $field => [$count, $length]) {
                        $boost = $request->boosts[$field] ?? 0.0;

                        if ($boost <= 0.0) {
                            continue;
                        }

                        $average = $averages[$language][$field] ?? 0.0;
                        $norm = $average > 0.0 ? 1 - $b + $b * $length / $average : 1.0;

                        $tf += $boost * $count / $norm;
                    }

                    if ($tf > 0.0) {
                        $frequencies[$docId] = ($frequencies[$docId] ?? 0.0) + $weight * $tf;
                    }
                }
            }

            $df = count($frequencies);

            if ($df === 0) {
                continue;
            }

            $total = 0;

            foreach (array_keys($languages) as $language) {
                $total += $docCount[$language] ?? 0;
            }

            $idf = log(1 + (max($total, $df) - $df + 0.5) / ($df + 0.5));

            foreach ($frequencies as $docId => $tf) {
                $scores[$docId] = ($scores[$docId] ?? 0.0) + $idf * $tf / ($k1 + $tf);
                $matched[$docId] = ($matched[$docId] ?? 0) + 1;
            }
        }

        if ($request->operator === 'and') {
            $need = count($groups);

            foreach ($matched as $docId => $count) {
                if ($count < $need) {
                    unset($scores[$docId]);
                }
            }
        }

        $matches = count($scores);

        if ($matches === 0) {
            return SearchResult::empty();
        }

        $ranked = [];

        foreach ($scores as $docId => $score) {
            $ranked[] = [$docId, $score];
        }

        usort($ranked, static fn (array $a, array $b): int => $b[1] <=> $a[1] ?: $a[0] <=> $b[0]);

        return new SearchResult(
            $this->hits($db, array_slice($ranked, $request->offset, $request->limit)),
            $matches,
        );
    }

    /**
     * Группы вариантов: на каждое слово запроса группа «термин → вес» (само слово и его синонимы).
     *
     * @return list<array<string, float>>
     */
    private function groups(SearchRequest $request, SynonymMap $synonyms, float $synonymWeight): array
    {
        $groups = [];

        foreach ($this->analyzer->queryTerms($request->text, $request->languages) as $terms) {
            $group = [];

            foreach ($terms as $term) {
                $group[$term] = 1.0;
            }

            foreach ($terms as $term) {
                foreach ($synonyms->variants($term) as $variant) {
                    $language = substr($variant, 0, (int) strpos($variant, ':'));

                    if (!isset($group[$variant]) && in_array($language, $request->languages, true)) {
                        $group[$variant] = $synonymWeight;
                    }
                }
            }

            # Повторяющееся слово запроса не должно удваивать оценку.
            $groups[md5(json_encode($group, JSON_THROW_ON_ERROR))] = $group;
        }

        return array_values($groups);
    }

    /**
     * Число документов и средняя длина полей по языкам.
     *
     * @param list<string> $languages
     * @return array{0: array<string, int>, 1: array<string, array<string, float>>}
     */
    private function statistics(Connection $db, int $indexId, array $languages): array
    {
        $marks = implode(',', array_fill(0, count($languages), '?'));

        $rows = $db->select(
            'select language, field, docs, total_len from ' . $db->withPrefix('search_stats')
            . " where index_id = ? and language in ({$marks})",
            [$indexId, ...$languages],
        );

        $docs = [];

        foreach ($rows as $row) {
            if ($row['field'] === '*') {
                $docs[(string) $row['language']] = (int) $row['docs'];
            }
        }

        $averages = [];

        foreach ($rows as $row) {
            if ($row['field'] !== '*') {
                $language = (string) $row['language'];
                $averages[$language][(string) $row['field']] = ($docs[$language] ?? 0) > 0
                    ? (int) $row['total_len'] / $docs[$language]
                    : 0.0;
            }
        }

        return [$docs, $averages];
    }

    /**
     * Словоформы терминов: термин → документ → поле → [частота, длина поля].
     *
     * @param list<string> $terms
     * @return array<string, array<int, array<string, array{0: int, 1: int}>>>
     */
    private function postings(Connection $db, int $indexId, array $terms): array
    {
        $postings = [];
        $table = $db->withPrefix('search_postings');

        foreach (array_chunk($terms, self::TERM_CHUNK) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));

            $rows = $db->select(
                "select term, doc_id, field, tf, len from {$table} where index_id = ? and term in ({$marks})",
                [$indexId, ...$chunk],
            );

            foreach ($rows as $row) {
                $postings[(string) $row['term']][(int) $row['doc_id']][(string) $row['field']] = [(int) $row['tf'], (int) $row['len']];
            }
        }

        return $postings;
    }

    /**
     * @param list<array{0: int, 1: float}> $page
     * @return list<Hit>
     */
    private function hits(Connection $db, array $page): array
    {
        if ($page === []) {
            return [];
        }

        $ids = array_column($page, 0);
        $marks = implode(',', array_fill(0, count($ids), '?'));

        $rows = $db->select(
            'select id, doc_key, language from ' . $db->withPrefix('search_documents') . " where id in ({$marks})",
            $ids,
        );

        $documents = [];

        foreach ($rows as $row) {
            $documents[(int) $row['id']] = $row;
        }

        $hits = [];

        foreach ($page as [$docId, $score]) {
            if (isset($documents[$docId])) {
                $hits[] = new Hit((string) $documents[$docId]['doc_key'], (string) $documents[$docId]['language'], round($score, 6));
            }
        }

        return $hits;
    }
}
