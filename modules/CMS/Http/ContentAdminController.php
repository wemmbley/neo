<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Services\PagePresenter;
use Modules\CMS\Services\PreviewLinks;
use Modules\CMS\Services\ContentHealer;
use Modules\CMS\Services\Themes;
use Neo\Network\Http\Request;

/**
 * Служебные адреса админки для записей и страниц: выдача приватной ссылки и серверный предпросмотр страницы.
 * Предпросмотр записи делает w-doc прямо в форме и сервера не требует.
 */
final class ContentAdminController
{
    /** Сегмент адреса => [модель, права, которых достаточно]. */
    private const TYPES = [
        'posts' => [Post::class, ['post.update', 'seo.edit']],
        'pages' => [Page::class, ['page.update', 'seo.edit']],
    ];

    public function __construct(
        private readonly PagePresenter $pages,
        private readonly PreviewLinks $previews,
    ) {}

    /** «Поделиться приватной ссылкой»: новая ссылка с временным токеном. Токен виден только в этом ответе. */
    public function share(Request $request, string $type, string $id): mixed
    {
        abort_if(!isset(self::TYPES[$type]), 404);

        [$class, $permissions] = self::TYPES[$type];
        $user = $this->user($request, ...$permissions);
        $entity = $class::query()->withoutTrashed()->where('id', (int) $id)->first();

        abort_if($entity === null, 404);

        $link = $this->previews->create($entity, (int) $user->getKey());

        return ['url' => url(PreviewLinks::url($link['token'])), 'expires_at' => $link['expires_at']];
    }

    /**
     * Готовая страница для вкладки «Предпросмотр»: любой статус, закрыта от индексации. Админка забирает этот HTML
     * запросом и показывает в iframe (srcdoc): Blade выполняется здесь, стили темы работают в браузере.
     */
    public function pagePreview(Request $request, string $id): mixed
    {
        $this->user($request, 'page.read', 'page.update', 'seo.edit');
        $page = Page::query()->withoutTrashed()->where('id', (int) $id)->first();

        abort_if(!$page instanceof Page, 404);

        ContentHealer::heal($page);   # нет файла шаблона или адреса: достраиваем, предпросмотр от них не зависит

        abort_if(!Themes::exists($page->template), 404);

        return response(
            (string) view(Themes::viewName($page->template), $this->pages->data($page, true)),
            200,
            ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private'],
        );
    }

    /** Нужен вошедший админ с любым из прав. */
    private function user(Request $request, string ...$permissions): mixed
    {
        $user = $request->user((config('admin.guard') ?: null));

        abort_if($user === null, 403);

        foreach ($permissions as $permission) {
            if ($user->hasPermissionTo($permission)) {
                return $user;
            }
        }

        abort(403);
    }
}
