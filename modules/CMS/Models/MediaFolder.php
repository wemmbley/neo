<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Папка медиабиблиотеки. system = 'uploads': папка загрузок пользователей (системная, не переименовывается и не удаляется). */
#[DB(table: 'media_folders', timestamps: true)]
class MediaFolder extends Model
{
    public const UPLOADS = 'uploads';

    #[PrimaryKey]
    public int $id;

    #[Column('parent_id')]
    public ?int $parentId = null;

    public string $name = '';
    public ?string $system = null;
    public int $sort = 0;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;

    /** Папка загрузок пользователей; создаётся при первом обращении. */
    public static function uploads(): self
    {
        $found = static::query()->where('system', self::UPLOADS)->first();

        if ($found instanceof self) {
            return $found;
        }

        $folder = new self();
        $folder->forceFill(['name' => 'uploads', 'system' => self::UPLOADS, 'parent_id' => null, 'sort' => -1, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')])->save();

        return $folder;
    }
}
