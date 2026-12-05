<?php

declare(strict_types=1);

namespace Modules\CMS\Observers;

use Modules\CMS\Services\Revisions;
use Neo\Information\Persistence\ORM\Model;

/**
 * Следит за записью или страницей (модель с константой REVISIONED): проставляет автора (created_by / updated_by) и пишет ревизию с изменениями колонок.
 * Записывает и тогда, когда запись правят не через админку (сидер, консоль, API): user_id тогда NULL.
 */
final class ContentObserver
{
    /** @var array<int, array{new: bool, old: array<string, mixed>}> снимок «до» по объекту модели, между saving и saved */
    private static array $snapshots = [];

    public function __construct(private readonly Revisions $revisions) {}

    public function saving(Model $post): void
    {
        $isNew = $post->getAttribute('id') === null;
        $userId = self::userId();

        if ($userId !== null) {
            $isNew && $post->getAttribute('created_by') === null && $post->setAttribute('created_by', $userId);
            $post->setAttribute('updated_by', $userId);
        }

        $original = [];

        foreach ($post::REVISIONED as $field) {
            $original[$field] = $post->getOriginal($field);
        }

        self::$snapshots[spl_object_id($post)] = ['new' => $isNew, 'old' => $original];
    }

    public function saved(Model $post): void
    {
        $snapshot = self::$snapshots[spl_object_id($post)] ?? null;
        unset(self::$snapshots[spl_object_id($post)]);

        if ($snapshot === null) {
            return;
        }

        $new = [];

        foreach ($post::REVISIONED as $field) {
            $new[$field] = $post->getAttribute($field);
        }

        $changes = Revisions::diff($snapshot['old'], $new, $post::REVISIONED);

        # Описание (JSON-документ) в ревизии не копируем целиком: хватит факта «изменено».
        if (isset($changes['description'])) {
            $changes['description'] = ['old' => null, 'new' => null];
        }

        $this->revisions->record($post, $snapshot['new'] ? 'created' : 'updated', $changes, self::userId());
    }

    private static function userId(): ?int
    {
        try {
            $user = request()->user((string) config('admin.guard', 'web'));

            return $user === null ? null : (int) $user->getKey();
        } catch (\Throwable) {
            return null;
        }
    }
}
