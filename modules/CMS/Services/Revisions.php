<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Revision;
use Neo\Information\Persistence\ORM\Model;

/**
 * Ревизии: кто, когда и что изменил. Наблюдатель записывает изменения колонок, ресурс дописывает в ту же ревизию то, что
 * хранится отдельно от модели (SEO, термины): за одно сохранение формы получается одна ревизия.
 */
final class Revisions
{
    /** @var array<string, Revision> последняя ревизия, созданная в этом запросе, по ключу «класс:id» */
    private static array $current = [];

    /**
     * @param array<string, array{old: mixed, new: mixed}> $changes
     */
    public function record(Model $entity, string $action, array $changes, ?int $userId): ?Revision
    {
        if ($changes === [] && $action !== 'created') {
            return null;
        }

        $revision = new Revision();
        $revision->forceFill([
            'revisionable_type' => $entity::class,
            'revisionable_id' => (int) $entity->getKey(),
            'user_id' => $userId,
            'action' => $action,
            'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => date('Y-m-d H:i:s'),
        ])->save();

        return self::$current[$entity::class . ':' . $entity->getKey()] = $revision;
    }

    /**
     * Дописывает изменения к ревизии текущего запроса; если её нет (менялось только SEO или термины), создаёт новую.
     *
     * @param array<string, array{old: mixed, new: mixed}> $changes
     */
    public function append(Model $entity, array $changes, ?int $userId): void
    {
        if ($changes === []) {
            return;
        }

        $key = $entity::class . ':' . $entity->getKey();
        $revision = self::$current[$key] ?? null;

        if (!$revision instanceof Revision) {
            $this->record($entity, 'updated', $changes, $userId);

            return;
        }

        $revision->forceFill(['changes' => json_encode($revision->changed() + $changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)])->save();
    }

    /** Забывает ревизии текущего запроса (между запросами воркера Swoole и в тестах). */
    public static function reset(): void
    {
        self::$current = [];
    }

    /**
     * Последние ревизии сущности, свежие сверху.
     *
     * @return list<Revision>
     */
    public function latest(Model $entity, int $limit = 10): array
    {
        $rows = Revision::query()
            ->where('revisionable_type', $entity::class)
            ->where('revisionable_id', (int) $entity->getKey())
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get();

        return array_values(is_iterable($rows) ? [...$rows] : []);
    }

    /**
     * Что изменилось между двумя наборами значений: только поля из $fields, только реально изменившиеся.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @param list<string> $fields
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(array $old, array $new, array $fields): array
    {
        $out = [];

        foreach ($fields as $field) {
            $before = $old[$field] ?? null;
            $after = $new[$field] ?? null;

            $norm = static fn (mixed $v): string => is_scalar($v) || $v === null ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE);

            if ($norm($before) !== $norm($after)) {
                # Документы (массивы) в ревизию целиком не копируем: хватит факта «изменено».
                $out[$field] = is_array($before) || is_array($after) ? ['old' => null, 'new' => null] : ['old' => $before, 'new' => $after];
            }
        }

        return $out;
    }
}
