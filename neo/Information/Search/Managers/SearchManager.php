<?php

declare(strict_types=1);

namespace Neo\Information\Search\Managers;

use Closure;
use Neo\Information\Cache\Contracts\CacheStoreContract;
use Neo\Information\Cache\Managers\CacheManager;
use Neo\Information\Lang\LangProcessor;
use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Analysis\StemmerRegistry;
use Neo\Information\Search\Contracts\Searchable;
use Neo\Information\Search\Contracts\StemmerContract;
use Neo\Information\Search\Contracts\SynonymSourceContract;
use Neo\Information\Search\Exceptions\IndexNotConfiguredException;
use Neo\Information\Search\Index\Document;
use Neo\Information\Search\Index\IndexSettings;
use Neo\Information\Search\Index\Indexer;
use Neo\Information\Search\Query\SearchQuery;
use Neo\Information\Search\Query\SearchRequest;
use Neo\Information\Search\Query\SearchResult;
use Neo\Information\Search\Query\Searcher;
use Neo\Information\Search\Synonyms\SynonymRegistry;
use Neo\Information\Search\Transfers\SearchTransfer;

/**
 * Полнотекстовый поиск Neo: фасад `Search`.
 *
 * Запись в индекс:
 *     Search::index('posts', new Document('42', 'ru', ['title' => '...', 'content' => '...']));
 *     Search::replace('posts', '42', [$ruDocument, $uaDocument]);   // все переводы записи разом
 *     Search::delete('posts', '42');
 *
 * Поиск:
 *     Search::query('posts', 'зимние худи')->lang('ru')->limit(20)->get();
 *
 * Расширение:
 *     Search::stemmer(new GermanStemmer());                 // свой язык
 *     Search::synonyms(new DatabaseSynonyms());             // свои синонимы
 */
class SearchManager
{
    public function __construct(
        private readonly SearchTransfer $config,
        private readonly Analyzer $analyzer,
        private readonly StemmerRegistry $stemmers,
        private readonly SynonymRegistry $synonyms,
        private readonly Indexer $indexer,
        private readonly Searcher $searcher,
        private readonly LangProcessor $lang,
        private readonly CacheManager $cache,
    ) {}

    # --------------------------------------------------------------- запись

    /**
     * Добавляет или обновляет документы (ключ + язык определяют документ). Возвращает число записанных.
     *
     * @param Document|iterable<Document> $documents
     */
    public function index(string $index, Document|iterable $documents): int
    {
        return $this->indexer->index($this->settings($index), $documents instanceof Document ? [$documents] : $documents);
    }

    /**
     * Заменяет все документы записи: прежние (во всех языках) удаляются, переданные добавляются.
     * Пустой список просто убирает запись из индекса.
     *
     * @param list<Document> $documents
     */
    public function replace(string $index, string $key, array $documents): void
    {
        $this->indexer->replace($this->settings($index), $key, $documents);
    }

    /**
     * Убирает запись из индекса (все языки или один). Возвращает число удалённых документов.
     */
    public function delete(string $index, string $key, ?string $language = null): int
    {
        return $this->indexer->delete($this->settings($index), $key, $language);
    }

    /**
     * Полностью очищает индекс.
     */
    public function flush(string $index): void
    {
        $this->indexer->flush($this->settings($index));
    }

    /**
     * Обновляет в индексе модель (вызывается наблюдателем при сохранении).
     */
    public function indexModel(Searchable $model): void
    {
        $this->replace($model->searchIndex(), $model->searchKey(), $model->searchDocuments());
    }

    /**
     * Убирает модель из индекса (вызывается наблюдателем при удалении).
     */
    public function deleteModel(Searchable $model): void
    {
        $this->delete($model->searchIndex(), $model->searchKey());
    }

    # --------------------------------------------------------------- поиск

    public function query(string $index, string $text): SearchQuery
    {
        return new SearchQuery($this, $index, $text);
    }

    /**
     * Выполняет запрос (его вызывает SearchQuery::get()).
     */
    public function execute(SearchQuery $query): SearchResult
    {
        $settings = $this->settings($query->index);

        $request = new SearchRequest(
            $settings,
            $query->text,
            $this->resolveLanguages($query->languages()),
            array_replace($settings->fields, $query->boosts()),
            $query->operator() ?? $this->config->operator,
            $query->limitValue(),
            $query->offsetValue(),
            $query->isCached() && $this->config->cacheEnabled ? ($query->ttl() ?? $this->config->cacheTtl) : null,
        );

        return $this->searcher->search(
            $request,
            $this->synonyms->map(),
            (float) $this->config->synonymWeight,
            $this->cacheStore(),
        );
    }

    /**
     * Языки поиска: заданные явно, а по умолчанию текущий язык интерфейса.
     *
     * @param list<string> $languages
     * @return list<string>
     */
    private function resolveLanguages(array $languages): array
    {
        if ($languages === []) {
            $languages = [$this->lang->getLocale()];
        }

        if (in_array('*', $languages, true)) {
            return $this->stemmers->languages();
        }

        return array_values(array_unique(array_map($this->stemmers->normalize(...), $languages)));
    }

    # --------------------------------------------------------------- расширение

    /**
     * Подключает свой стеммер (или заменяет встроенный).
     *
     * @param StemmerContract|Closure(): StemmerContract $stemmer
     */
    public function stemmer(StemmerContract|Closure $stemmer, ?string $language = null): static
    {
        $this->stemmers->register($stemmer, $language);

        return $this;
    }

    /**
     * Псевдоним языка: локаль «ua» ведёт на стеммер «uk».
     */
    public function alias(string $alias, string $language): static
    {
        $this->stemmers->alias($alias, $language);

        return $this;
    }

    /**
     * Подключает ещё один источник синонимов.
     */
    public function synonyms(SynonymSourceContract $source): static
    {
        $this->synonyms->add($source);

        return $this;
    }

    # --------------------------------------------------------------- прочее

    /**
     * Основы слов текста: удобно для отладки («как поиск видит это слово»).
     *
     * @return list<string>
     */
    public function analyze(string $text, ?string $language = null): array
    {
        return $this->analyzer->analyze($text, $language ?? $this->lang->getLocale());
    }

    /**
     * Настройки индекса из конфига.
     */
    public function settings(string $index): IndexSettings
    {
        $config = $this->config->indexes[$index] ?? null;

        if (!is_array($config)) {
            throw new IndexNotConfiguredException("Индекс [{$index}] не описан в app/Config/Search.php (ключ `indexes`).");
        }

        return IndexSettings::fromArray($index, $config);
    }

    /**
     * Имена индексов из конфига.
     *
     * @return list<string>
     */
    public function indexes(): array
    {
        return array_map('strval', array_keys($this->config->indexes));
    }

    private function cacheStore(): ?CacheStoreContract
    {
        return $this->config->cacheEnabled ? $this->cache->store($this->config->cache) : null;
    }
}
