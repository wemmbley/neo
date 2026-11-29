<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\ORM\Attributes;

use Attribute;

/**
 * Мягкое удаление: delete() ставит метку времени, а запросы модели не видят помеченные записи.
 * Нужно публичное свойство под колонку (`public ?string $deletedAt = null;`).
 *
 *     #[SoftDeletes]                       // свойство deletedAt (колонка deleted_at)
 *     #[SoftDeletes(property: 'removedAt')]
 *
 * Запросы: withTrashed(), onlyTrashed(), withoutTrashed(). Модель: trashed(), restore(), forceDelete().
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class SoftDeletes
{
    public function __construct(public readonly string $property = 'deletedAt') {}
}
