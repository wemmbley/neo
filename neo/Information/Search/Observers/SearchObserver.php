<?php

declare(strict_types=1);

namespace Neo\Information\Search\Observers;

use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Search\Contracts\Searchable;
use Neo\Information\Search\Managers\SearchManager;

/**
 * Держит индекс в актуальном состоянии: сохранение модели обновляет её документы,
 * удаление (в том числе мягкое) убирает их.
 *
 *     #[ObservedBy(SearchObserver::class)]
 *     class Post extends Model implements Searchable { ... }
 *
 * Модели без интерфейса Searchable наблюдатель игнорирует. Восстановление мягко удалённой модели
 * события ORM не вызывает: после него запустите `search:reindex`.
 */
final class SearchObserver
{
    public function __construct(private readonly SearchManager $search) {}

    public function saved(Model $model): void
    {
        if ($model instanceof Searchable) {
            $this->search->indexModel($model);
        }
    }

    public function deleted(Model $model): void
    {
        if ($model instanceof Searchable) {
            $this->search->deleteModel($model);
        }
    }
}
