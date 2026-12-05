<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/**
 * Комментарий к любой сущности (запись, страница, товар): commentable_type + commentable_id.
 * Иерархия через parent_id. Статусы: pending (ждёт модерации), approved, rejected, spam, trash.
 */
#[DB(table: 'comments', timestamps: true)]
class Comment extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const SPAM = 'spam';
    public const TRASH = 'trash';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED, self::SPAM, self::TRASH];

    #[PrimaryKey]
    public int $id;

    #[Column('commentable_type')]
    public string $commentableType = '';

    #[Column('commentable_id')]
    public int $commentableId = 0;

    #[Column('parent_id')]
    public ?int $parentId = null;

    #[Column('user_id')]
    public ?int $userId = null;

    #[Column('author_name')]
    public ?string $authorName = null;

    #[Column('author_email')]
    public ?string $authorEmail = null;

    public string $body = '';
    public string $status = self::PENDING;
    public ?string $ip = null;

    #[Column('user_agent')]
    public ?string $userAgent = null;

    #[Column('created_at')]
    public ?string $createdAt = null;

    #[Column('updated_at')]
    public ?string $updatedAt = null;
}
