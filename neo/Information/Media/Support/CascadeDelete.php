<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\MediaManager;
use Neo\Information\Persistence\ORM\Model;

/**
 * Слушатель `orm.deleted: *`: модель с файлами удалена насовсем, удаляем и файлы.
 * Мягкое удаление (`exists` остаётся true) файлы не трогает.
 */
final class CascadeDelete
{
    /** @param list<mixed> $payload */
    public function __invoke(string $event, array $payload): void
    {
        $model = $payload[0] ?? null;

        if (!$model instanceof Model || !$model instanceof HasMedia || $model->exists || $model->getKey() === null) {
            return;
        }

        if ($model->shouldDeletePreservingMedia()) {
            return;
        }

        $class = MediaManager::current()->modelClass();

        foreach ($class::query()
            ->where('model_type', '=', $model::class)
            ->where('model_id', '=', $model->getKey())
            ->get() as $media) {
            $media->delete();
        }
    }
}
