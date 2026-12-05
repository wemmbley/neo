<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Ревизия сущности: кто (user_id), когда (created_at) и что изменил (changes: {поле: {old, new}}). */
#[DB(table: 'revisions', timestamps: false)]
class Revision extends Model
{
    #[PrimaryKey]
    public int $id;

    #[Column('revisionable_type')]
    public string $revisionableType = '';

    #[Column('revisionable_id')]
    public int $revisionableId = 0;

    #[Column('user_id')]
    public ?int $userId = null;

    public string $action = 'updated';

    public ?string $changes = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    /** @return array<string, array{old: mixed, new: mixed}> */
    public function changed(): array
    {
        $decoded = json_decode((string) $this->changes, true);

        return is_array($decoded) ? $decoded : [];
    }
}
