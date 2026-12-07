<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Перевод сущности на один язык (полиморфно): переведённые поля в data (JSON). */
#[DB(table: 'cms_translations', timestamps: true)]
class Translation extends Model
{
    #[PrimaryKey]
    public int $id;

    #[Column('translatable_type')]
    public string $translatableType = '';

    #[Column('translatable_id')]
    public int $translatableId = 0;

    public string $locale = '';
    public ?string $data = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    /** @return array<string, mixed> */
    public function values(): array
    {
        $decoded = $this->data === null || $this->data === '' ? [] : json_decode($this->data, true);

        return is_array($decoded) ? $decoded : [];
    }
}
