<?php

declare(strict_types=1);

namespace Neo\Information\Search\Transfers;

use Neo\Information\Transfer\Transfer;
use Neo\Information\Validator\Rule;

/**
 * Настройки поиска (app/Config/Search.php). У каждого ключа есть значение по умолчанию,
 * поэтому в конфиге достаточно указать то, что меняется (обычно `indexes` и `synonyms`).
 */
class SearchTransfer extends Transfer
{
    /** Соединение с БД для таблиц индекса (null: соединение по умолчанию). */
    public ?string $connection = null;

    /** Хранилище кэша Neo для результатов и синонимов (null: хранилище по умолчанию). */
    public ?string $cache = null;

    /** Кэшировать ли результаты поиска. */
    public bool $cacheEnabled = true;

    /** Сколько секунд живёт закэшированный результат (запись в индекс сбрасывает его раньше). */
    public int $cacheTtl = 300;

    /** Сколько слов помнит кэш основ в памяти воркера. */
    public int $stemCacheSize = 100000;

    /**
     * Свои стеммеры: язык => класс, реализующий StemmerContract. Встроенные ru, uk и en подключены
     * всегда; запись с тем же языком заменяет встроенный. Те же стеммеры можно подключить через `Search::stemmer()`.
     *
     * @var array<string, class-string>
     */
    public array $stemmers = [];

    /**
     * Псевдонимы языков: код локали => код языка стеммера («ua» => «uk»).
     *
     * @var array<string, string>
     */
    public array $aliases = ['ua' => 'uk'];

    /** Отбрасывать ли стоп-слова. */
    public bool $stopWords = true;

    /**
     * Свои списки стоп-слов: язык => слова (заменяют встроенный список языка).
     *
     * @var array<string, list<string>>
     */
    public array $stopWordLists = [];

    /** Оператор по умолчанию: «or» (достаточно любого слова) или «and» (нужны все). */
    public string $operator = 'or';

    /** Вес синонима относительно самого слова запроса (1 означает «равноправен»). */
    public int|float $synonymWeight = 0.8;

    /**
     * Группы синонимов (формат в SynonymSourceContract).
     *
     * @var array<string, list<list<string>>>
     */
    public array $synonyms = [];

    /**
     * Индексы: имя => ['fields' => [поле => вес], 'k1' => ..., 'b' => ..., 'source' => Model::class].
     *
     * @var array<string, array<string, mixed>>
     */
    public array $indexes = [];

    public function validateConnection(Rule $connection): Rule
    {
        return $connection->string()->nullable();
    }

    public function validateCache(Rule $cache): Rule
    {
        return $cache->string()->nullable();
    }

    public function validateCacheTtl(Rule $cacheTtl): Rule
    {
        return $cacheTtl->int()->min(1);
    }

    public function validateStemCacheSize(Rule $size): Rule
    {
        return $size->int()->min(0);
    }

    public function validateStemmers(Rule $stemmers): Rule
    {
        return $stemmers->array();
    }

    public function validateOperator(Rule $operator): Rule
    {
        return $operator->string()->in(['or', 'and']);
    }

    public function validateSynonymWeight(Rule $weight): Rule
    {
        return $weight->numeric()->min(0);
    }

    public function validateIndexes(Rule $indexes): Rule
    {
        return $indexes->array();
    }
}
