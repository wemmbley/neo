<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

/** Все комментарии. */
class CommentResource extends CommentBaseResource
{
    public static ?string $slug = 'comments';
    public static int $order = 40;
}
