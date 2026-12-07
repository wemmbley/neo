<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\Number;
use Modules\Admin\Fields\Panel;
use Modules\Admin\ResourceRequest;

/**
 * Настройки комментариев: модерация и где комментарии разрешены (на уровне вида ресурса). Запрет для конкретной
 * записи или страницы ставится в её форме, в панели «Обсуждение».
 */
class CommentSettingsResource extends SettingsResource
{
    public static ?string $slug = 'comment-settings';
    public static int $order = 91;

    protected function group(): string
    {
        return 'comments';
    }

    public function fields(ResourceRequest $request): array
    {
        return [
            Panel::make('cms::cms.comment.settings_moderation', [
                Boolean::make('cms::cms.comment.moderate_all', 'moderate_all')->switch()->help('cms::cms.comment.moderate_all_help'),
                Boolean::make('cms::cms.comment.auto_approve_registered', 'auto_approve_registered')->switch()->help('cms::cms.comment.auto_approve_registered_help'),
                Boolean::make('cms::cms.comment.moderate_first', 'moderate_first')->switch()->help('cms::cms.comment.moderate_first_help'),
            ]),
            Panel::make('cms::cms.comment.settings_where', [
                Boolean::make('cms::cms.comment.posts_enabled', 'posts_enabled')->switch()->default(true),
                Boolean::make('cms::cms.comment.pages_enabled', 'pages_enabled')->switch(),
            ]),
            Panel::make('cms::cms.comment.settings_protection', [
                Number::make('cms::cms.comment.max_depth', 'max_depth')->rules('required', 'integer', 'min:1', 'max:10')->help('cms::cms.comment.max_depth_help'),
                Number::make('cms::cms.comment.rate_limit', 'rate_limit')->rules('required', 'integer', 'min:1', 'max:100')->help('cms::cms.comment.rate_limit_help'),
            ]),
        ];
    }
}
