<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Term;
use Modules\CMS\Services\ContentHealer;
use Modules\CMS\Services\Frontend;
use Modules\CMS\Services\Locales;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\SeoMetaStore;
use Modules\CMS\Services\Settings;
use Modules\CMS\Services\Translations;
use Neo\Information\Persistence\ORM\Model;

/**
 * sitemap.xml и robots.txt. Карта содержит только то, что видит посетитель: опубликованные записи и страницы (без noindex),
 * рубрики и метки с записями, главную. У сущностей с переводами добавляются xhtml:link hreflang на каждый язык и своя
 * строка url на каждом языке. Что входит в карту, задают «SEO сайта».
 */
final class SeoController
{
    public function sitemap(): mixed
    {
        $site = Settings::group('seo');

        if (!empty($site['noindex_site'])) {
            return response('', 404, ['X-Robots-Tag' => 'noindex']);
        }

        $translations = new Translations();
        $seoStore = new SeoMetaStore();
        $rows = [];

        $add = function (string $path, ?string $modified, ?Model $entity = null) use (&$rows, $translations): void {
            $langs = [Locales::default()];

            if ($entity !== null) {
                $langs = array_merge($langs, $translations->locales($entity, $entity instanceof Term ? 'name' : 'title'));
            } else {
                $langs = Locales::all();
            }

            $alternates = [];

            foreach ($langs as $code) {
                $alternates[$code] = url(Locales::url($path, $code));
            }

            foreach ($langs as $code) {
                $rows[] = ['loc' => $alternates[$code], 'lastmod' => $modified, 'alternates' => count($langs) > 1 ? $alternates : []];
            }
        };

        $add('/', null);

        if (($site['sitemap_posts'] ?? true) !== false) {
            foreach ((new Frontend())->allPosts() as $post) {
                $this->entry($post, $seoStore, $add);
            }
        }

        if (($site['sitemap_pages'] ?? true) !== false) {
            foreach (Page::query()->withoutTrashed()->orderBy('id')->get() as $page) {
                $page->isVisible() && $this->entry($page, $seoStore, $add);
            }
        }

        if (($site['sitemap_terms'] ?? true) !== false) {
            foreach ((new Frontend())->usedTerms() as $term) {
                $kind = (int) $term->taxonomyId === (int) \Modules\CMS\Models\Taxonomy::ensure(\Modules\CMS\Models\Taxonomy::TAG)->getKey() ? 'tag' : 'category';
                $add('/' . $kind . '/' . $term->slug, $term->updatedAt, $term);
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

        foreach ($rows as $row) {
            $xml .= "  <url>\n    <loc>" . $this->esc($row['loc']) . "</loc>\n";
            $row['lastmod'] !== null && $xml .= '    <lastmod>' . date('c', strtotime((string) $row['lastmod']) ?: time()) . "</lastmod>\n";

            foreach ($row['alternates'] as $code => $href) {
                $xml .= '    <xhtml:link rel="alternate" hreflang="' . $this->esc($code) . '" href="' . $this->esc($href) . "\"/>\n";
            }

            $xml .= "  </url>\n";
        }

        return response($xml . '</urlset>' . "\n", 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function robots(): mixed
    {
        $site = Settings::group('seo');
        $admin = '/' . trim((string) config('admin.url', 'admin'), '/') . '/';
        $lines = ['User-agent: *'];

        if (!empty($site['noindex_site'])) {
            $lines[] = 'Disallow: /';
        } else {
            $lines = [...$lines, 'Disallow: ' . $admin, 'Disallow: /preview/', 'Disallow: /cms/', 'Allow: /'];
            $lines[] = '';
            $lines[] = 'Sitemap: ' . url('/sitemap.xml');
        }

        $extra = trim((string) ($site['robots_extra'] ?? ''));
        $extra !== '' && array_push($lines, '', $extra);

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** Строка карты для записи или страницы: без пермалинка достраивает его, закрытые от индексации пропускает. */
    private function entry(Model $entity, SeoMetaStore $seo, \Closure $add): void
    {
        if (str_starts_with((string) $seo->load($entity)['seo_robots'], 'noindex')) {
            return;
        }

        $path = ContentHealer::heal($entity);

        $path !== null && $add(PermalinkManager::url($path), $entity->getAttribute('updated_at') ?: null, $entity);
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
