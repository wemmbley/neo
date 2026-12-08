<?php

declare(strict_types=1);

namespace Neo\Network\Docs;

use Closure;
use Neo\Network\Http\FileResponse;
use Neo\Network\Http\JsonResponse;
use Neo\Network\Http\RedirectResponse;
use Neo\Network\Http\Request;
use Neo\Network\Http\ViewResponse;

/**
 * Маршруты документации: страницы, картинки рядом с markdown и поиск.
 */
final class DocsController
{
    /**
     * @param Closure(): ?DocsSearch $search ленивая сборка поиска (контейнер, БД) только когда он нужен
     */
    public function __construct(
        private readonly DocsRepository $docs,
        private readonly Closure $search,
    ) {}

    /**
     * `/docs`: первая страница документации.
     */
    public function index(Request $request): ViewResponse|RedirectResponse
    {
        $home = (string) $this->docs->config('home', '');
        $node = $home !== '' ? $this->docs->find($home) : null;
        $node = $node !== null && !$node->isFolder() ? $node : $this->docs->first($node);

        if ($node === null) {
            return $this->render(null, 404);
        }

        return new RedirectResponse($this->docs->url($node));
    }

    public function page(Request $request, string $path = ''): ViewResponse|RedirectResponse
    {
        $node = $this->docs->find(rawurldecode($path));

        if ($node === null) {
            return $this->render(null, 404);
        }

        if ($node->isFolder()) {
            $first = $this->docs->first($node);

            return $first === null ? $this->render(null, 404) : new RedirectResponse($this->docs->url($first));
        }

        return $this->render($node, 200);
    }

    public function asset(Request $request, string $path = ''): FileResponse|ViewResponse
    {
        $file = $this->docs->resolveFile($path) ?? $this->docs->resolveFile(rawurldecode($path));
        $allowed = array_map('strtolower', (array) $this->docs->config('assets.extensions', []));

        if ($file === null || !in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $allowed, true)) {
            return $this->render(null, 404);
        }

        return new FileResponse($file, 200, [
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $search = ($this->search)();
        $available = $search !== null && $search->enabled();
        $results = [];

        if ($available && mb_strlen($query) >= 2) {
            $results = $search->search($query, max(1, (int) $this->docs->config('search.limit', 8)));
            $available = $search->sync();
        }

        return new JsonResponse(
            ['available' => $available, 'query' => $query, 'results' => $results],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function render(?DocsNode $node, int $status): ViewResponse
    {
        $page = $node !== null ? $this->docs->page($node) : null;
        [$prev, $next] = $node !== null ? $this->docs->neighbours($node) : [null, null];

        return new ViewResponse('docs::page', [
            'docs' => $this->docs,
            'tree' => $this->docs->tree(),
            'page' => $page,
            'node' => $node,
            'trail' => $node !== null ? $this->docs->trail($node) : [],
            'prev' => $prev,
            'next' => $next,
            'siteTitle' => (string) $this->docs->config('title', 'Документация'),
            'brand' => (string) $this->docs->config('brand', 'Neo'),
            'suffix' => (string) $this->docs->config('suffix', 'Docs'),
            'searchEnabled' => (bool) $this->docs->config('search.enabled', true),
            'base' => $this->docs->base(),
        ], $status);
    }
}
