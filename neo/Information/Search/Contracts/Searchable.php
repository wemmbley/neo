<?php

declare(strict_types=1);

namespace Neo\Information\Search\Contracts;

use Neo\Information\Search\Index\Document;

/**
 * Модель, которая попадает в поисковый индекс.
 *
 * Достаточно реализовать интерфейс и повесить наблюдателя `#[ObservedBy(SearchObserver::class)]`:
 * при сохранении и удалении модели индекс обновится сам.
 *
 *     #[ObservedBy(SearchObserver::class)]
 *     class Post extends Model implements Searchable
 *     {
 *         public function searchIndex(): string { return 'posts'; }
 *         public function searchKey(): string { return (string) $this->id; }
 *         public function searchDocuments(): array
 *         {
 *             return [new Document($this->searchKey(), 'ru', ['title' => $this->title, 'content' => $this->body])];
 *         }
 *     }
 */
interface Searchable
{
    /**
     * Имя индекса из app/Config/Search.php.
     */
    public function searchIndex(): string;

    /**
     * Ключ записи: он же возвращается в результатах поиска.
     */
    public function searchKey(): string;

    /**
     * Документы записи: по одному на язык. Пустой список убирает запись из индекса
     * (например, для неопубликованного черновика).
     *
     * @return list<Document>
     */
    public function searchDocuments(): array;
}
