<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Services\PagePresenter;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\PostPresenter;
use Modules\CMS\Services\PreviewLinks;
use Modules\CMS\Services\Themes;
use Neo\Network\Http\Request;

/**
 * Публичные страницы: записи /post/{slug}, страницы в корне (/about), приватный предпросмотр /preview/{token}.
 * Старый адрес отвечает 308 на актуальный; неопубликованное (и ещё не наступившее по дате) отдаёт 404.
 * Вывод берётся из темы, если она его переопределила (Post.blade.php), иначе из встроенного cms::Post.
 */
final class PublicController
{
    public function __construct(
        private readonly PermalinkManager $permalinks,
        private readonly PreviewLinks $previews,
        private readonly PostPresenter $posts,
        private readonly PagePresenter $pages,
    ) {}

    public function post(Request $request, string $slug): mixed
    {
        return $this->resolve(PostResource::PREFIX . '/' . $slug);
    }

    /**
     * Всё, что не совпало с другими маршрутами: ищем страницу по пермалинку в корне. Не нашли, обычный 404.
     * Подключается как fallback, поэтому маршруты приложения всегда сильнее.
     */
    public function fallback(Request $request, string $fallbackPlaceholder = ''): mixed
    {
        return $this->resolve($request->path());
    }

    public function preview(Request $request, string $token): mixed
    {
        $row = $this->previews->resolve($token);

        abort_if($row === null, 404);

        $entity = match ($row->previewableType) {
            Post::class => Post::query()->withoutTrashed()->where('id', $row->previewableId)->first(),
            Page::class => Page::query()->withoutTrashed()->where('id', $row->previewableId)->first(),
            default => null,
        };

        abort_if($entity === null, 404);

        return response(
            $this->render($entity, true),
            200,
            ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'],
        );
    }

    /** Находит сущность по адресу (любому, в том числе старому) и отдаёт страницу или 308 на актуальный адрес. */
    private function resolve(string $path): mixed
    {
        $found = $this->permalinks->find($path);

        abort_if($found === null, 404);

        $entity = match ($found->permalinkableType) {
            Post::class => Post::query()->withoutTrashed()->where('id', $found->permalinkableId)->first(),
            Page::class => Page::query()->withoutTrashed()->where('id', $found->permalinkableId)->first(),
            default => null,
        };

        abort_if($entity === null || !$entity->isVisible(), 404);

        if (!$found->isCurrent) {
            $current = $this->permalinks->current($entity);

            abort_if($current === null, 404);

            # 308 сохраняет метод запроса и говорит поисковику, что адрес сменился насовсем.
            return redirect(PermalinkManager::url($current->path), 308);
        }

        return response($this->render($entity, false));
    }

    private function render(Post|Page $entity, bool $preview): string
    {
        if ($entity instanceof Post) {
            return (string) view(Themes::view('Post', 'cms::Post'), $this->posts->data($entity, $preview));
        }

        abort_if(!Themes::exists($entity->template), 404);

        return (string) view(Themes::viewName($entity->template), $this->pages->data($entity, $preview));
    }
}
