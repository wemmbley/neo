<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Translation;
use Neo\Information\Persistence\ORM\Model;

/**
 * Контентные переводы сущностей (таблица cms_translations) и SEO переводов (seo_meta.locale).
 * Хранится только то, что перевели: пустые поля не пишутся, а переведённая сущность без заголовка считается непереведённой.
 */
final class Translations
{
    /** Поля SEO, которые переводятся (остальное: canonical и robots общие для всех языков). */
    public const SEO_FIELDS = ['seo_title', 'seo_description', 'seo_og_title', 'seo_og_description'];

    public function find(Model $entity, string $locale): ?Translation
    {
        try {
            $found = Translation::query()
                ->where('translatable_type', $entity::class)
                ->where('translatable_id', (int) $entity->getKey())
                ->where('locale', $locale)
                ->first();
        } catch (\Throwable) {
            return null;   // таблицы ещё нет (до миграции)
        }

        return $found instanceof Translation ? $found : null;
    }

    /**
     * Переведённые поля сущности на языке (пустой массив, если перевода нет).
     *
     * @return array<string, mixed>
     */
    public function get(Model $entity, string $locale): array
    {
        return $this->find($entity, $locale)?->values() ?? [];
    }

    /** SEO-поля перевода: ['seo_title' => ..., ...] (пустые строки, если не заполнены). */
    public function seo(Model $entity, string $locale): array
    {
        return (new SeoMetaStore())->load($entity, $locale);
    }

    /** Есть ли у сущности перевод на язык: нужен переведённый заголовок (поле $titleField). */
    public function exists(Model $entity, string $locale, string $titleField = 'title'): bool
    {
        return trim((string) ($this->get($entity, $locale)[$titleField] ?? '')) !== '';
    }

    /**
     * Языки, на которые сущность переведена (из включённых).
     *
     * @return list<string>
     */
    public function locales(Model $entity, string $titleField = 'title'): array
    {
        return array_values(array_filter(Locales::enabled(), fn (string $locale): bool => $this->exists($entity, $locale, $titleField)));
    }

    /**
     * Записывает перевод. Пустые значения убираются; когда не осталось ничего, строка удаляется.
     * Возвращает изменения для ревизии: ['title' => ['old' => .., 'new' => ..]].
     *
     * @param array<string, mixed> $values поле => значение
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function save(Model $entity, string $locale, array $values): array
    {
        $row = $this->find($entity, $locale);
        $before = $row?->values() ?? [];
        $after = $before;

        foreach ($values as $field => $value) {
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '' || $value === []) {
                unset($after[$field]);
            } else {
                $after[$field] = $value;
            }
        }

        $changes = Revisions::diff($before, $after, array_values(array_unique([...array_keys($before), ...array_keys($after)])));

        if ($changes === []) {
            return [];
        }

        if ($after === []) {
            $row?->delete();

            return $changes;
        }

        $now = date('Y-m-d H:i:s');
        $row ??= new Translation();
        $row->forceFill([
            'translatable_type' => $entity::class,
            'translatable_id' => (int) $entity->getKey(),
            'locale' => $locale,
            'data' => json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => $now,
        ] + ($row->getAttribute('id') === null ? ['created_at' => $now] : []))->save();

        return $changes;
    }

    /** Удаляет все переводы сущности (при полном удалении). */
    public function forget(Model $entity): void
    {
        Translation::query()
            ->where('translatable_type', $entity::class)
            ->where('translatable_id', (int) $entity->getKey())
            ->delete();
    }
}
