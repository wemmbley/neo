<?php

declare(strict_types=1);

namespace Neo\Information\Search;

use Closure;
use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;
use Neo\Information\Search\Contracts\Searchable;
use Neo\Information\Search\Contracts\StemmerContract;
use Neo\Information\Search\Contracts\SynonymSourceContract;
use Neo\Information\Search\Index\Document;
use Neo\Information\Search\Index\IndexSettings;
use Neo\Information\Search\Managers\SearchManager;
use Neo\Information\Search\Query\SearchQuery;

/**
 * @method static int index(string $index, Document|iterable $documents)
 * @method static void replace(string $index, string $key, array $documents)
 * @method static int delete(string $index, string $key, ?string $language = null)
 * @method static void flush(string $index)
 * @method static void indexModel(Searchable $model)
 * @method static void deleteModel(Searchable $model)
 * @method static SearchQuery query(string $index, string $text)
 * @method static SearchManager stemmer(StemmerContract|Closure $stemmer, ?string $language = null)
 * @method static SearchManager alias(string $alias, string $language)
 * @method static SearchManager synonyms(SynonymSourceContract $source)
 * @method static list<string> analyze(string $text, ?string $language = null)
 * @method static IndexSettings settings(string $index)
 * @method static list<string> indexes()
 */
#[FacadeOf(SearchManager::class)]
final class Search extends Facade {}
