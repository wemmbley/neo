<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\SeoMeta;
use Neo\Information\Persistence\ORM\Model;

/** Чтение и запись SEO-метаданных сущности (таблица seo_meta, полиморфно). locale = NULL: мастер-язык. */
final class SeoMetaStore
{
    /** Поля формы => колонки seo_meta. */
    public const FIELDS = [
        'seo_title' => 'title',
        'seo_description' => 'description',
        'seo_canonical' => 'canonical',
        'seo_robots' => 'robots',
        'seo_og_title' => 'og_title',
        'seo_og_description' => 'og_description',
    ];

    public function find(Model $entity, ?string $locale = null): ?SeoMeta
    {
        $query = SeoMeta::query()
            ->where('seoable_type', $entity::class)
            ->where('seoable_id', (int) $entity->getKey());

        $locale === null ? $query->whereNull('locale') : $query->where('locale', $locale);

        $found = $query->first();

        return $found instanceof SeoMeta ? $found : null;
    }

    /**
     * Значения для формы: ['seo_title' => ..., ...] (пустые строки, если записи нет).
     *
     * @return array<string, string>
     */
    public function load(Model $entity, ?string $locale = null): array
    {
        $meta = $this->find($entity, $locale);
        $out = [];

        foreach (self::FIELDS as $field => $column) {
            $out[$field] = (string) ($meta?->getAttribute($column) ?? '');
        }

        # Раньше из формы в robots мог попасть массив, записанный строкой «Array»: считаем это «не задано».
        in_array($out['seo_robots'], ['', 'index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'], true) || $out['seo_robots'] = '';

        return $out;
    }

    /**
     * Сохраняет значения формы. Возвращает изменения для ревизии: ['seo_title' => ['old' => .., 'new' => ..]].
     *
     * @param array<string, mixed> $values ключи из FIELDS
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function save(Model $entity, array $values, ?string $locale = null): array
    {
        $before = $this->load($entity, $locale);
        $after = [];

        foreach (self::FIELDS as $field => $column) {
            $after[$field] = array_key_exists($field, $values) ? trim((string) $values[$field]) : $before[$field];
        }

        $changes = Revisions::diff($before, $after, array_keys(self::FIELDS));

        if ($changes === []) {
            return [];
        }

        $meta = $this->find($entity, $locale) ?? new SeoMeta();
        $row = [
            'seoable_type' => $entity::class,
            'seoable_id' => (int) $entity->getKey(),
            'locale' => $locale,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $meta->getAttribute('id') === null && $row['created_at'] = $row['updated_at'];

        foreach (self::FIELDS as $field => $column) {
            $row[$column] = $after[$field] === '' ? null : $after[$field];
        }

        $meta->forceFill($row)->save();

        return $changes;
    }

    /** Удаляет SEO-данные сущности (при полном удалении). */
    public function forget(Model $entity): void
    {
        SeoMeta::query()->where('seoable_type', $entity::class)->where('seoable_id', (int) $entity->getKey())->delete();
    }
}
