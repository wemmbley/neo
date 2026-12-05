<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\CMS\Models\Comment;
use Modules\CMS\Services\Comments;
use Neo\Information\Persistence\ORM\Builder;

/**
 * «Модерируемые»: пул комментариев, которые ждут решения (pending). В меню с бейджем числа новых.
 * Одобрили или отклонили, и комментарий уходит из этого списка.
 */
class ModerationResource extends CommentBaseResource
{
    public static ?string $slug = 'moderation';
    public static int $order = 41;

    /** Только ждущие модерации. */
    public static function query(bool $trashed = false): Builder
    {
        return parent::query($trashed)->where('status', Comment::PENDING);
    }

    /** Число новых комментариев для бейджа; 0 бейдж не показывает. */
    public function badge(): string|int|float|array|false|null
    {
        $count = (new Comments())->pendingCount();

        return $count > 0 ? $count : false;
    }
}
