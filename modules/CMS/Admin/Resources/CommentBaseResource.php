<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Action;
use Modules\Admin\Fields\DateTime;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Models\Comment;
use Modules\CMS\Services\Comments;
use Neo\Information\Persistence\ORM\Model;

/**
 * Основа списков комментариев: поля, действия модерации (одобрить, отклонить, спам, в корзину).
 * Наследники: CommentResource (все) и ModerationResource («Модерируемые»: только ждущие решения, с бейджем).
 */
abstract class CommentBaseResource extends Resource
{
    public static ?string $model = Comment::class;

    /** Комментарий удаляется насовсем (мягкого удаления нет): «удалён» это статус trash. */
    public static bool $softDeletes = false;

    public function fields(ResourceRequest $request): array
    {
        $statuses = [];

        foreach (Comment::STATUSES as $status) {
            $statuses[$status] = (string) __('cms::cms.comment.status.' . $status);
        }

        return [
            ID::make()->sortable(),
            Text::make('cms::cms.comment.author', 'author_name')->rules('nullable', 'string', 'max:120'),
            Text::make('cms::cms.comment.email', 'author_email')->type('email')->rules('nullable', 'email', 'max:190')->hideFromIndex(),
            Textarea::make('cms::cms.comment.body', 'body')->rows(5)->rules('required', 'string', 'max:5000'),
            Select::make('cms::cms.comment.status_label', 'status')->options($statuses)->rules('required'),
            Text::make('IP', 'ip')->readonly()->hideFromForm(),
            Text::make('cms::cms.comment.entity', 'commentable_type')->readonly()
                ->displayUsing(static fn (mixed $value): string => $value === null ? '' : substr((string) strrchr('\\' . $value, '\\'), 1)),
            Text::make('cms::cms.comment.entity_id', 'commentable_id')->readonly()->hideFromIndex(),
            DateTime::make('cms::cms.comment.created_at', 'created_at')->readonly()->sortable(),
        ];
    }

    /** Действия модерации: для выбранных строк и для одной. */
    public function actions(): array
    {
        $comments = new Comments();
        $set = static fn (string $status): \Closure => static function (array $records) use ($comments, $status): void {
            foreach ($records as $record) {
                $record instanceof Comment && $comments->setStatus($record, $status);
            }
        };

        return [
            Action::make('approve', (string) __('cms::cms.comment.action.approve'))->icon('check')->handle($set(Comment::APPROVED)),
            Action::make('reject', (string) __('cms::cms.comment.action.reject'))->icon('ban')->handle($set(Comment::REJECTED)),
            Action::make('spam', (string) __('cms::cms.comment.action.spam'))->icon('triangle-exclamation')->handle($set(Comment::SPAM)),
            Action::make('trash', (string) __('cms::cms.comment.action.trash'))->icon('trash')->danger()->handle($set(Comment::TRASH)),
        ];
    }

    /** Новые не создаются в админке: комментарии приходят с сайта. */
    public function afterSave(\Neo\Network\Http\Request $request, Model $model, bool $creating, string $action): mixed
    {
        return null;
    }
}
