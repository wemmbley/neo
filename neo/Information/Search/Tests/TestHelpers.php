<?php

declare(strict_types=1);

require_once __DIR__ . '/../../Cache/Tests/TestHelpers.php';

use Neo\Information\Lang\LangProcessor;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Analysis\StemmerRegistry;
use Neo\Information\Search\Analysis\Stemmers\EnglishStemmer;
use Neo\Information\Search\Analysis\Stemmers\RussianStemmer;
use Neo\Information\Search\Analysis\Stemmers\UkrainianStemmer;
use Neo\Information\Search\Analysis\StopWords;
use Neo\Information\Search\Index\Indexer;
use Neo\Information\Search\Index\SearchSchema;
use Neo\Information\Search\Managers\SearchManager;
use Neo\Information\Search\Query\Searcher;
use Neo\Information\Search\Synonyms\ArraySynonymSource;
use Neo\Information\Search\Synonyms\SynonymCompiler;
use Neo\Information\Search\Synonyms\SynonymRegistry;
use Neo\Information\Search\Transfers\SearchTransfer;

/**
 * Свежая SQLite в памяти с таблицами поискового индекса.
 */
function search_db(): DatabaseManager
{
    $db = new DatabaseManager([
        'default' => 'sqlite',
        'connections' => ['sqlite' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
            'timezone' => '+00:00',
        ]],
    ]);

    SearchSchema::define(fn (string $name, Closure $callback) => $db->connection()->schema()->create($name, $callback));

    return $db;
}

/**
 * Реестр со встроенными стеммерами, как в провайдере.
 */
function search_registry(int $memoLimit = 100_000): StemmerRegistry
{
    return (new StemmerRegistry($memoLimit))
        ->register(new RussianStemmer())
        ->register(new UkrainianStemmer())
        ->register(new EnglishStemmer())
        ->alias('ua', 'uk');
}

function search_analyzer(?StemmerRegistry $registry = null): Analyzer
{
    return new Analyzer($registry ?? search_registry());
}

/**
 * Полностью собранный поиск на SQLite в памяти и кэше в массиве.
 *
 * @param array<string, mixed> $config переопределения app/Config/Search.php
 * @return stdClass{manager: SearchManager, db: DatabaseManager, analyzer: Analyzer, registry: StemmerRegistry, lang: LangProcessor, cache: \Neo\Information\Cache\Managers\CacheManager}
 */
function search_stack(array $config = [], string $locale = 'ru'): stdClass
{
    $transfer = new SearchTransfer(array_replace([
        'indexes' => ['posts' => ['fields' => ['title' => 5, 'tags' => 3, 'content' => 1]]],
    ], $config));

    $stack = new stdClass();
    $stack->db = search_db();
    $stack->registry = search_registry($transfer->stemCacheSize);
    $stack->analyzer = new Analyzer(
        $stack->registry,
        stopWords: new StopWords($transfer->stopWordLists),
        useStopWords: $transfer->stopWords,
    );
    $stack->cache = cache_manager(['array' => ['driver' => 'array']]);
    $stack->lang = new LangProcessor($locale, 'en');

    $synonyms = new SynonymRegistry(
        new SynonymCompiler($stack->analyzer),
        $stack->registry,
        fn () => $transfer->cacheEnabled ? $stack->cache->store($transfer->cache) : null,
    );

    if ($transfer->synonyms !== []) {
        $synonyms->add(new ArraySynonymSource($transfer->synonyms));
    }

    $stack->manager = new SearchManager(
        $transfer,
        $stack->analyzer,
        $stack->registry,
        $synonyms,
        new Indexer($stack->db, $stack->analyzer),
        new Searcher($stack->db, $stack->analyzer),
        $stack->lang,
        $stack->cache,
    );

    return $stack;
}
