<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Models\Permalink;
use Modules\CMS\Models\Post;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\PostPresenter;
use Modules\CMS\Services\PreviewLinks;
use Neo\Network\Http\Request;

/**
 * Публичные страницы записей: /post/{slug} и приватный предпросмотр /preview/{token}.
 * Старый адрес записи отвечает 308 на актуальный; неопубликованное (и ещё не наступившее по дате) отдаёт 404.
 */
final class PublicController
{
    public function __construct(
        private readonly PermalinkManager $permalinks,
        private readonly PreviewLinks $previews,
        private readonly PostPresenter $presenter,
    ) {}

    public function post(Request $request, string $slug): mixed
    {
        $found = $this->permalinks->find(PostResource::PREFIX . '/' . $slug);

        abort_if($found === null || $found->permalinkableType !== Post::class, 404);

        $post = Post::query()->withoutTrashed()->where('id', $found->permalinkableId)->first();

        abort_if(!$post instanceof Post || !$post->isVisible(), 404);

        if (!$found->isCurrent) {
            $current = $this->permalinks->current($post);

            abort_if($current === null, 404);

            # 308 сохраняет метод запроса и говорит поисковику, что адрес сменился насовсем.
            return redirect(PermalinkManager::url($current->path), 308);
        }

        return response((string) view('cms::Post', $this->presenter->data($post)));
    }

    public function preview(Request $request, string $token): mixed
    {
        $row = $this->previews->resolve($token);

        abort_if($row === null || $row->previewableType !== Post::class, 404);

        $post = Post::query()->withoutTrashed()->where('id', $row->previewableId)->first();

        abort_if(!$post instanceof Post, 404);

        return response(
            (string) view('cms::Post', $this->presenter->data($post, true)),
            200,
            ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'],
        );
    }
}
