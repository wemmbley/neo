<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Page;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Support\PageContext;

/** Данные для Blade-файла страницы: $page (PageContext), $seo, $siteName, $preview и общие данные сайта (см. Site). */
final class PagePresenter
{
    /** @return array<string, mixed> */
    public function data(Page $page, bool $preview = false, ?string $locale = null): array
    {
        $locale ??= Locales::default();
        $translations = new Translations();
        $tr = $locale === Locales::default() ? [] : $translations->get($page, $locale);
        $permalink = (new PermalinkManager())->current($page);
        $path = $permalink === null ? null : PermalinkManager::url($permalink->path);
        $image = $page->getFirstMediaUrl('preview_image');
        $taxonomies = new Taxonomies();
        $seo = (new SeoMetaStore())->load($page, $locale === Locales::default() ? null : $locale);
        $translated = array_merge([Locales::default()], $translations->locales($page));
        $title = trim((string) ($tr['title'] ?? '')) !== '' ? (string) $tr['title'] : $page->title;
        $excerpt = trim((string) ($tr['excerpt'] ?? '')) !== '' ? (string) $tr['excerpt'] : ($tr === [] ? (string) $page->excerpt : '');

        $context = new PageContext(array_replace(
            $page->extra(),
            $seo,
            [
                'id' => (int) $page->getKey(),
                'title' => $title,
                'slug' => $page->slug,
                'excerpt' => $excerpt,
                'status' => $page->status,
                'published_at' => $page->publishedAt,
                'updated_at' => $page->updatedAt,
                'url' => $path === null ? null : Locales::url($path, $locale),
                'image' => $image !== '' ? $image : null,
                'categories' => $taxonomies->namesFor($page, Taxonomy::CATEGORY),
                'tags' => $taxonomies->namesFor($page, Taxonomy::TAG),
                'locale' => $locale,
            ],
        ));

        return [
            'page' => $context,
            'title' => $title,
            'preview' => $preview,
            'seo' => SeoHead::build($page, $title, $excerpt, $path, $image !== '' ? $image : null, $preview, $locale, $translated, 'website'),
        ] + Site::data($locale, $path, $translated);
    }
}
