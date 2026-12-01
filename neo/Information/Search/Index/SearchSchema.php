<?php

declare(strict_types=1);

namespace Neo\Information\Search\Index;

use Closure;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Таблицы поискового индекса. Общее описание для миграции и для тестов.
 *
 *  - search_indexes   имя индекса и его версия (растёт при каждой записи, по ней сбрасывается кэш результатов);
 *  - search_documents документы: ключ записи + язык;
 *  - search_postings  «термин → документ → поле», частота слова и длина поля (для BM25);
 *  - search_stats     число документов и суммарная длина полей по языкам (для средней длины).
 */
final class SearchSchema
{
    /**
     * @param Closure(string, Closure(Blueprint): void): void $create как создать таблицу: fn ($name, $callback) => ...
     */
    public static function define(Closure $create): void
    {
        $create('search_indexes', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->unique();
            $table->bigInteger('version')->default(0);
        });

        $create('search_documents', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('index_id');
            $table->string('doc_key', 191);
            $table->string('language', 16);
            $table->text('lengths');
            $table->unique(['index_id', 'doc_key', 'language'], 'search_documents_key');
        });

        $create('search_postings', static function (Blueprint $table): void {
            $table->unsignedBigInteger('index_id');
            $table->string('term', 100);
            $table->unsignedBigInteger('doc_id');
            $table->string('field', 48);
            $table->integer('tf');
            $table->integer('len');
            $table->primary(['index_id', 'term', 'doc_id', 'field']);
            $table->index('doc_id');
        });

        $create('search_stats', static function (Blueprint $table): void {
            $table->unsignedBigInteger('index_id');
            $table->string('language', 16);
            $table->string('field', 48);
            $table->bigInteger('docs')->default(0);
            $table->bigInteger('total_len')->default(0);
            $table->primary(['index_id', 'language', 'field']);
        });
    }
}
