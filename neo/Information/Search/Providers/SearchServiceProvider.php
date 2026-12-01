<?php

declare(strict_types=1);

namespace Neo\Information\Search\Providers;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Information\Cache\Contracts\CacheStoreContract;
use Neo\Information\Cache\Managers\CacheManager;
use Neo\Information\Lang\LangProcessor;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Analysis\StemmerRegistry;
use Neo\Information\Search\Analysis\Stemmers\EnglishStemmer;
use Neo\Information\Search\Analysis\Stemmers\RussianStemmer;
use Neo\Information\Search\Analysis\Stemmers\UkrainianStemmer;
use Neo\Information\Search\Analysis\StopWords;
use Neo\Information\Search\Console\SearchReindexCommand;
use Neo\Information\Search\Contracts\StemmerContract;
use Neo\Information\Search\Exceptions\SearchException;
use Neo\Information\Search\Index\Indexer;
use Neo\Information\Search\Managers\SearchManager;
use Neo\Information\Search\Query\Searcher;
use Neo\Information\Search\Synonyms\ArraySynonymSource;
use Neo\Information\Search\Synonyms\SynonymCompiler;
use Neo\Information\Search\Synonyms\SynonymRegistry;
use Neo\Information\Search\Transfers\SearchTransfer;

class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(base_path('app/Config/Search.php'), 'search');
        $this->loadMigrations(__DIR__ . '/../Migrations');

        $this->singleton(SearchTransfer::class, fn () => new SearchTransfer((array) config('search')));

        $this->singleton(StemmerRegistry::class, function ($c): StemmerRegistry {
            $config = $c->make(SearchTransfer::class);
            $registry = new StemmerRegistry($config->stemCacheSize);

            # Встроенные стеммеры подключаются лениво: класс создаётся при первом использовании языка.
            $registry->register(fn () => new RussianStemmer(), 'ru');
            $registry->register(fn () => new UkrainianStemmer(), 'uk');
            $registry->register(fn () => new EnglishStemmer(), 'en');

            # Стеммеры из конфига добавляются к ним и могут заменять встроенные.
            foreach ($config->stemmers as $language => $class) {
                if (!is_string($class) || !is_subclass_of($class, StemmerContract::class)) {
                    throw new SearchException("Стеммер языка [{$language}] в app/Config/Search.php должен быть классом, реализующим " . StemmerContract::class . '.');
                }

                $registry->register(fn () => new $class(), (string) $language);
            }

            foreach ($config->aliases as $alias => $language) {
                $registry->alias((string) $alias, (string) $language);
            }

            return $registry;
        });

        $this->singleton(Analyzer::class, function ($c): Analyzer {
            $config = $c->make(SearchTransfer::class);

            return new Analyzer(
                $c->make(StemmerRegistry::class),
                stopWords: new StopWords($config->stopWordLists),
                useStopWords: $config->stopWords,
            );
        });

        $this->singleton(SynonymRegistry::class, function ($c): SynonymRegistry {
            $config = $c->make(SearchTransfer::class);

            $registry = new SynonymRegistry(
                new SynonymCompiler($c->make(Analyzer::class)),
                $c->make(StemmerRegistry::class),
                static fn (): ?CacheStoreContract => $config->cacheEnabled
                    ? $c->make(CacheManager::class)->store($config->cache)
                    : null,
            );

            if ($config->synonyms !== []) {
                $registry->add(new ArraySynonymSource($config->synonyms));
            }

            return $registry;
        });

        $this->singleton(Indexer::class, fn ($c) => new Indexer(
            $c->make(DatabaseManager::class),
            $c->make(Analyzer::class),
            $c->make(SearchTransfer::class)->connection,
        ));

        $this->singleton(Searcher::class, fn ($c) => new Searcher(
            $c->make(DatabaseManager::class),
            $c->make(Analyzer::class),
            $c->make(SearchTransfer::class)->connection,
        ));

        $this->singleton(SearchManager::class, fn ($c) => new SearchManager(
            $c->make(SearchTransfer::class),
            $c->make(Analyzer::class),
            $c->make(StemmerRegistry::class),
            $c->make(SynonymRegistry::class),
            $c->make(Indexer::class),
            $c->make(Searcher::class),
            $c->make(LangProcessor::class),
            $c->make(CacheManager::class),
        ));

        $this->commands([SearchReindexCommand::class]);
    }
}
