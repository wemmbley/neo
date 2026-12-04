<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Models\Post;
use Modules\CMS\Services\PreviewLinks;
use Neo\Network\Http\Request;

/** Служебные адреса админки для записей: выдача приватной ссылки. Предпросмотр во вкладке делает w-doc в браузере. */
final class PostAdminController
{
    public function __construct(
        private readonly PreviewLinks $previews,
    ) {}

    /** «Поделиться приватной ссылкой»: новая ссылка с временным токеном. Токен виден только в этом ответе. */
    public function share(Request $request, string $id): mixed
    {
        $user = $this->user($request, 'post.update', 'seo.edit');
        $post = Post::query()->withoutTrashed()->where('id', (int) $id)->first();

        abort_if(!$post instanceof Post, 404);

        $link = $this->previews->create($post, (int) $user->getKey());

        return ['url' => url(PreviewLinks::url($link['token'])), 'expires_at' => $link['expires_at']];
    }

    /** Нужен вошедший админ с любым из прав. */
    private function user(Request $request, string ...$permissions): mixed
    {
        $user = $request->user((string) config('admin.guard', 'web'));

        abort_if($user === null, 403);

        foreach ($permissions as $permission) {
            if ($user->hasPermissionTo($permission)) {
                return $user;
            }
        }

        abort(403);
    }
}
