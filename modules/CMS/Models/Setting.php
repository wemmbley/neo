<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Группа настроек CMS (site, comments): значения в data (JSON). */
#[DB(table: 'cms_settings', timestamps: true)]
class Setting extends Model
{
    #[PrimaryKey]
    public int $id;

    public string $name = '';

    public ?string $data = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    /** Запись группы; создаёт при первом обращении. */
    public static function forGroup(string $name): self
    {
        $found = static::query()->where('name', $name)->first();

        if ($found instanceof self) {
            return $found;
        }

        $row = new self();
        $row->forceFill(['name' => $name, 'data' => '{}', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')])->save();

        return $row;
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $decoded = json_decode((string) $this->data, true);

        return is_array($decoded) ? $decoded : [];
    }
}
