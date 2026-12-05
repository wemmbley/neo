<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Neo\Information\Persistence\ORM\Attributes\Column;
use Neo\Information\Persistence\ORM\Attributes\DB;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;

/** Приватная ссылка предпросмотра. В БД только sha256 токена. */
#[DB(table: 'preview_tokens', timestamps: false)]
class PreviewToken extends Model
{
    #[PrimaryKey]
    public int $id;

    #[Column('previewable_type')]
    public string $previewableType = '';

    #[Column('previewable_id')]
    public int $previewableId = 0;

    #[Column('token_hash')]
    public string $tokenHash = '';

    #[Column('expires_at')]
    public string $expiresAt = '';

    #[Column('created_by')]
    public ?int $createdBy = null;

    #[Column('created_at')]
    public ?string $createdAt = null;
}
