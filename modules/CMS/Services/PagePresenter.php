<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Page;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Support\PageContext;

/** Данные для Blade-файла страницы: $page (PageContext), $seo, $siteName, $preview. */
final class PagePresenter
{
    /** @return array<string, mixed> */
    public function data(Page $page, bool $preview = false): array
    {
        $permalink = (new PermalinkManager())->current($page);
        $url = $permalink === null ? null : url(PermalinkManager::url($permalink->path));
        $image = $page->getFirstMediaUrl('preview_image');
        $taxonomies = new Taxonomies();
        $seo = (new SeoMetaStore())->load($page);

        $context = new PageContext(array_replace(
            $page->extra(),
            $seo,
            [
                'id' => (int) $page->getKey(),
                'title' => $page->title,
                'slug' => $page->slug,
                'excerpt' => $page->excerpt,
                'status' => $page->status,
                'published_at' => $page->publishedAt,
                'updated_at' => $page->updatedAt,
                'url' => $url,
                'image' => $image !== '' ? $image : null,
                'categories' => $taxonomies->namesFor($page, Taxonomy::CATEGORY),
                'tags' => $taxonomies->namesFor($page, Taxonomy::TAG),
            ],
        ));

        return [
            'page' => $context,
            'title' => $page->title,
            'preview' => $preview,
            'siteName' => (string) config('app.name', 'Neo'),
            'seo' => SeoHead::build($page, $page->title, (string) $page->excerpt, $url, $image !== '' ? $image : null, $preview),
        ];
    }
}
