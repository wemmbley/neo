<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Permalink;
use Modules\CMS\Support\Slugger;
use Neo\Information\Persistence\ORM\Model;

/**
 * Пермалинки сущностей. Правила:
 *  - path уникален на уровне БД: два одинаковых адреса создать нельзя;
 *  - смена адреса не удаляет старый: старая строка получает is_current = 0 и отвечает 308 на новую;
 *  - адрес, который когда-либо был у сущности, можно вернуть: строка снова становится актуальной;
 *  - чужой адрес (в том числе старый, чужой) занять нельзя.
 */
final class PermalinkManager
{
    /**
     * Закрепляет за сущностью адрес `$prefix/$slug` (prefix может быть пустым: страница в корне).
     * Возвращает актуальный Permalink. Если адрес занят другой сущностью, бросает LogicException (проверяйте isTaken()).
     */
    public function assign(Model $entity, string $prefix, string $slug): Permalink
    {
        $path = self::path($prefix, $slug);
        $type = $entity::class;
        $id = (int) $entity->getKey();

        $existing = Permalink::query()->where('path', $path)->first();

        if ($existing instanceof Permalink && ($existing->permalinkableType !== $type || $existing->permalinkableId !== $id)) {
            throw new \LogicException("Адрес «{$path}» уже занят другой сущностью.");
        }

        if ($existing instanceof Permalink && $existing->isCurrent) {
            return $existing;
        }

        # Все прежние адреса сущности перестают быть актуальными, актуальным становится новый (или возвращённый старый).
        Permalink::query()
            ->where('permalinkable_type', $type)
            ->where('permalinkable_id', $id)
            ->update(['is_current' => 0]);

        if ($existing instanceof Permalink) {
            $existing->forceFill(['is_current' => 1])->save();

            return $existing;
        }

        $permalink = new Permalink();
        $permalink->forceFill([
            'path' => $path,
            'permalinkable_type' => $type,
            'permalinkable_id' => $id,
            'is_current' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ])->save();

        return $permalink;
    }

    /** Занят ли адрес кем-то, кроме $except (сущность, которая сейчас сохраняется; null: для новой). */
    public function isTaken(string $prefix, string $slug, ?Model $except = null): bool
    {
        $existing = Permalink::query()->where('path', self::path($prefix, $slug))->first();

        if (!$existing instanceof Permalink) {
            return false;
        }

        return $except === null
            || $existing->permalinkableType !== $except::class
            || $existing->permalinkableId !== (int) $except->getKey();
    }

    /**
     * Свободный адрес: если $slug занят, добавляет -2, -3 ... Для автогенерации из заголовка.
     * Для адреса, который ввёл человек, используйте isTaken() и сообщите об ошибке.
     */
    public function unique(string $prefix, string $slug, ?Model $except = null): string
    {
        $base = $slug === '' ? 'item' : $slug;
        $candidate = $base;

        for ($i = 2; $this->isTaken($prefix, $candidate, $except); $i++) {
            $candidate = $base . '-' . $i;
        }

        return $candidate;
    }

    /** Ищет запись по адресу (любому, в том числе старому). */
    public function find(string $path): ?Permalink
    {
        $path = self::normalize($path);

        return $path === '' ? null : Permalink::query()->where('path', $path)->first();
    }

    /** Актуальный адрес сущности (или null, если адреса ещё нет). */
    public function current(Model $entity): ?Permalink
    {
        $found = Permalink::query()
            ->where('permalinkable_type', $entity::class)
            ->where('permalinkable_id', (int) $entity->getKey())
            ->where('is_current', 1)
            ->first();

        return $found instanceof Permalink ? $found : null;
    }

    /** Адрес для отображения: «/post/moi-post». */
    public static function url(string $path): string
    {
        return '/' . ltrim($path, '/');
    }

    public static function path(string $prefix, string $slug): string
    {
        return self::normalize(trim($prefix, '/') === '' ? $slug : trim($prefix, '/') . '/' . $slug);
    }

    private static function normalize(string $path): string
    {
        return strtolower(trim(rawurldecode($path), '/'));
    }

    /** Для проверки формы: слаг не пуст и корректен. */
    public static function validSlug(string $slug): bool
    {
        return Slugger::isValid($slug);
    }
}
