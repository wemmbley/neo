<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Widgets;

use Modules\Admin\Admin;
use Modules\Admin\Widgets\Widget;
use Modules\CMS\Admin\Resources\CommentResource;
use Modules\CMS\Admin\Resources\PageResource;
use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Models\Comment;
use Modules\CMS\Models\Status;
use Throwable;

/**
 * Дашборд: сколько в CMS записей, страниц и комментариев. Не зависит от выбранного периода.
 *
 * Регистрируется модулем через Dashboard::extend() (см. CMSServiceProvider): когда CMS выключена (`cms.enabled = false`)
 * или в проекте нет админки, виджет просто не появляется на дашборде, ничего убирать вручную не нужно.
 * Каждая плитка видна только тому, у кого есть право смотреть соответствующий список.
 */
class ContentStatsWidget extends Widget
{
    protected string $view = 'cms::Admin.Widgets.ContentStats';

    public function key(): string
    {
        return 'cms-content-stats';
    }

    public function visible(Admin $admin): bool
    {
        return $this->tiles($admin) !== [];
    }

    public function data(Admin $admin): array
    {
        return ['tiles' => $this->tiles($admin)];
    }

    /**
     * Плитки счётчиков, доступные пользователю.
     *
     * @return list<array{label: string, icon: string, url: string, total: int, note: string}>
     */
    private function tiles(Admin $admin): array
    {
        $tiles = [];

        if ($admin->can('viewAny', PostResource::class)) {
            $tiles[] = [
                'label' => (string) __('cms::cms.post.plural'), 'icon' => 'fa-solid fa-newspaper', 'url' => $admin->url(PostResource::slug()),
                'total' => $this->count(PostResource::query()),
                'note' => (string) __('cms::cms.widget.published', ['count' => $this->count(PostResource::query()->where('status', Status::PUBLISHED))]),
            ];
        }

        if ($admin->can('viewAny', PageResource::class)) {
            $tiles[] = [
                'label' => (string) __('cms::cms.page.plural'), 'icon' => 'fa-solid fa-file-lines', 'url' => $admin->url(PageResource::slug()),
                'total' => $this->count(PageResource::query()),
                'note' => (string) __('cms::cms.widget.published', ['count' => $this->count(PageResource::query()->where('status', Status::PUBLISHED))]),
            ];
        }

        if ($admin->can('viewAny', CommentResource::class)) {
            $tiles[] = [
                'label' => (string) __('cms::cms.comment.plural'), 'icon' => 'fa-solid fa-comments', 'url' => $admin->url(CommentResource::slug()),
                'total' => $this->count(CommentResource::query()),
                'note' => (string) __('cms::cms.widget.pending', ['count' => $this->count(CommentResource::query()->where('status', Comment::PENDING))]),
            ];
        }

        return $tiles;
    }

    /** Число записей запроса; сбой (таблицы ещё нет) не должен ронять весь дашборд. */
    private function count(object $query): int
    {
        try {
            return (int) $query->count();
        } catch (Throwable) {
            return 0;
        }
    }
}
