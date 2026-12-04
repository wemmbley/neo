<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Modules\CMS\Support\Slugger;
use Neo\Information\Persistence\Database\Facades\DB;
use Neo\Information\Persistence\ORM\Model;

/**
 * Термины и их привязка к сущностям. Привязать термин можно к любой модели (Post, Page, товар): связь полиморфная,
 * строки лежат в termables.
 */
final class Taxonomies
{
    /**
     * Список для Select: id => название; у иерархичной таксономии вложенность показана тире («— Дочерняя»).
     *
     * @return array<int, string>
     */
    public function options(string $code, ?int $excludeId = null): array
    {
        $taxonomy = Taxonomy::ensure($code);
        $rows = Term::query()->where('taxonomy_id', (int) $taxonomy->getKey())->orderBy('sort')->orderBy('name')->get();

        $byParent = [];

        foreach ($rows as $term) {
            $byParent[(int) ($term->parentId ?? 0)][] = $term;
        }

        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $byParent, $excludeId, $taxonomy): void {
            foreach ($byParent[$parent] ?? [] as $term) {
                if ($excludeId !== null && (int) $term->getKey() === $excludeId) {
                    continue;   // себя и своих потомков в родители не предлагаем
                }

                $out[(int) $term->getKey()] = str_repeat('— ', $taxonomy->isHierarchical ? $depth : 0) . $term->name;
                $walk((int) $term->getKey(), $depth + 1);
            }
        };

        $walk(0, 0);

        return $out;
    }

    /**
     * ID терминов сущности в таксономии.
     *
     * @return list<int>
     */
    public function idsFor(Model $entity, string $code): array
    {
        $taxonomy = Taxonomy::ensure($code);

        $linked = DB::table('termables')
            ->where('termable_type', $entity::class)
            ->where('termable_id', (int) $entity->getKey())
            ->pluck('term_id');

        if ($linked === []) {
            return [];
        }

        $ids = Term::query()->where('taxonomy_id', (int) $taxonomy->getKey())->whereIn('id', array_map('intval', $linked))->pluck('id');

        return array_values(array_map('intval', is_array($ids) ? $ids : [...$ids]));
    }

    /**
     * Названия терминов сущности: для тегов в Select (значения-строки).
     *
     * @return list<string>
     */
    public function namesFor(Model $entity, string $code): array
    {
        $ids = $this->idsFor($entity, $code);

        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (Term::query()->whereIn('id', $ids)->orderBy('name')->get() as $term) {
            $names[] = $term->name;
        }

        return $names;
    }

    /**
     * Заменяет термины сущности в таксономии. Возвращает, что было и что стало (для ревизии) или null, если не менялось.
     *
     * @param list<int> $termIds
     * @return array{old: list<int>, new: list<int>}|null
     */
    public function sync(Model $entity, string $code, array $termIds): ?array
    {
        $taxonomy = Taxonomy::ensure($code);
        $new = array_values(array_unique(array_map('intval', $termIds)));
        $valid = $new === [] ? [] : array_map('intval', [...Term::query()->where('taxonomy_id', (int) $taxonomy->getKey())->whereIn('id', $new)->pluck('id')]);
        $new = array_values(array_intersect($new, $valid));   // чужие и несуществующие id отбрасываем
        $old = $this->idsFor($entity, $code);

        sort($old);
        $sorted = $new;
        sort($sorted);

        if ($old === $sorted) {
            return null;
        }

        $type = $entity::class;
        $id = (int) $entity->getKey();
        $all = Term::query()->where('taxonomy_id', (int) $taxonomy->getKey())->pluck('id');

        if ($all !== [] && [...$all] !== []) {
            DB::table('termables')->where('termable_type', $type)->where('termable_id', $id)->whereIn('term_id', array_map('intval', [...$all]))->delete();
        }

        foreach ($new as $position => $termId) {
            DB::table('termables')->insert(['term_id' => $termId, 'termable_type' => $type, 'termable_id' => $id, 'sort' => $position]);
        }

        return ['old' => $old, 'new' => $new];
    }

    /**
     * Метки по названиям: несуществующие создаёт. Возвращает ID для sync().
     *
     * @param list<string> $names
     * @return list<int>
     */
    public function tagIds(array $names, ?int $userId = null): array
    {
        $taxonomy = Taxonomy::ensure(Taxonomy::TAG);
        $ids = [];

        foreach ($names as $name) {
            $name = trim((string) $name);
            $slug = Slugger::slug($name);

            if ($name === '' || $slug === '') {
                continue;
            }

            $term = Term::query()->where('taxonomy_id', (int) $taxonomy->getKey())->where('slug', $slug)->first();

            if (!$term instanceof Term) {
                $term = new Term();
                $term->forceFill([
                    'taxonomy_id' => (int) $taxonomy->getKey(),
                    'name' => $name,
                    'slug' => $slug,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ])->save();
            }

            $ids[] = (int) $term->getKey();
        }

        return array_values(array_unique($ids));
    }

    /** Отвязывает сущность от всех терминов (при полном удалении). */
    public function detachAll(Model $entity): void
    {
        DB::table('termables')->where('termable_type', $entity::class)->where('termable_id', (int) $entity->getKey())->delete();
    }
}
