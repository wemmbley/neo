<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Neo\Information\Persistence\Database\Facades\DB;
use Neo\Information\Persistence\ORM\Model;

/** Запрет комментариев для конкретной сущности (таблица comment_locks). */
final class CommentLocks
{
    public function isLocked(Model $entity): bool
    {
        try {
            return DB::table('comment_locks')
                ->where('commentable_type', $entity::class)
                ->where('commentable_id', (int) $entity->getKey())
                ->count() > 0;
        } catch (\Throwable) {
            return false;   // таблицы ещё нет
        }
    }

    public function set(Model $entity, bool $locked): void
    {
        $type = $entity::class;
        $id = (int) $entity->getKey();

        if ($this->isLocked($entity) === $locked) {
            return;
        }

        $query = DB::table('comment_locks')->where('commentable_type', $type)->where('commentable_id', $id);

        $locked
            ? DB::table('comment_locks')->insert(['commentable_type' => $type, 'commentable_id' => $id])
            : $query->delete();
    }
}
