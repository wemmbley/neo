<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Neo\Information\Persistence\ORM\Model;

/**
 * Мета-теги страницы для <head>: SEO-метаданные сущности (на языке запроса) с запасными значениями, canonical,
 * hreflang, Open Graph, Twitter Card и Schema.org (Organization и WebSite). Результат отдаётся в шаблоны как $seo
 * и выводится партиалом cms::Partials.Head.
 *
 * Для сущностей: build(). Для главной, архивов и ошибок (нет сущности): plain().
 */
final class SeoHead
{
    /**
     * @param string       $fallbackDescription описание, если мета-описание пусто (краткое описание или начало текста)
     * @param ?string      $path                адрес без языкового префикса ('/post/a'): из него строятся canonical и hreflang
     * @param ?string      $image               изображение для соцсетей
     * @param bool         $preview             предпросмотр никогда не индексируется, что бы ни стояло в SEO
     * @param list<string> $translated          языки, на которых сущность есть (мастер-язык входит всегда)
     * @return array<string, mixed>
     */
    public static function build(
        Model $entity,
        string $title,
        string $fallbackDescription,
        ?string $path,
        ?string $image,
        bool $preview,
        ?string $locale = null,
        array $translated = [],
        string $type = 'article',
    ): array {
        $locale ??= Locales::default();
        $master = $locale === Locales::default();
        $seo = (new SeoMetaStore())->load($entity, $master ? null : $locale);
        $fallbackDescription = trim($fallbackDescription);

        $head = self::plain(
            $seo['seo_title'] !== '' ? $seo['seo_title'] : $title,
            $seo['seo_description'] !== '' ? $seo['seo_description'] : $fallbackDescription,
            $path,
            $locale,
            $translated,
            $type,
            $image,
            $preview,
        );

        # Свой canonical и robots задаются у мастер-сущности и общие для языков; canonical у перевода всегда собственный адрес.
        $master && $seo['seo_canonical'] !== '' && $head['canonical'] = $seo['seo_canonical'];

        if (!$preview) {
            $robots = $head['robots'] === 'noindex,nofollow' ? $head['robots'] : (string) ((new SeoMetaStore())->load($entity)['seo_robots'] ?: 'index,follow');
            $head['robots'] = $robots;
        }

        $head['og_title'] = $seo['seo_og_title'] !== '' ? $seo['seo_og_title'] : $head['title'];
        $head['og_description'] = $seo['seo_og_description'] !== '' ? $seo['seo_og_description'] : $head['description'];

        return $head;
    }

    /**
     * Мета-теги без сущности.
     *
     * @param list<string> $translated
     * @return array<string, mixed>
     */
    public static function plain(
        string $title,
        string $description,
        ?string $path,
        ?string $locale = null,
        array $translated = [],
        string $type = 'website',
        ?string $image = null,
        bool $preview = false,
    ): array {
        $locale ??= Locales::default();
        $site = Settings::group('seo');
        $url = $path === null ? null : url(Locales::url($path, $locale));
        $image = $image ?: ((string) ($site['default_og_image'] ?? '') ?: null);
        $image !== null && !preg_match('#^https?://#i', $image) && $image = url($image);

        $alternates = [];

        if ($path !== null && !$preview) {
            $langs = $translated === [] ? Locales::all() : $translated;

            if (count($langs) > 1) {
                foreach ($langs as $code) {
                    $alternates[] = ['hreflang' => $code, 'url' => url(Locales::url($path, $code))];
                }

                $alternates[] = ['hreflang' => 'x-default', 'url' => url(Locales::url($path, Locales::default()))];
            }
        }

        $closed = $preview || (bool) ($site['noindex_site'] ?? false);

        return [
            'title' => $title,
            'description' => trim($description),
            'canonical' => $url,
            'robots' => $closed ? 'noindex,nofollow' : 'index,follow',
            'lang' => Locales::info($locale)['lang'],
            'og_locale' => Locales::info($locale)['og'],
            'og_type' => $type,
            'og_title' => $title,
            'og_description' => trim($description),
            'og_image' => $image,
            'twitter_site' => (string) ($site['twitter_site'] ?? ''),
            'url' => $url,
            'alternates' => $alternates,
            'jsonld' => self::jsonLd($site, $preview),
        ];
    }

    /** Schema.org Organization и WebSite одним блоком (если не предпросмотр). */
    private static function jsonLd(array $site, bool $preview): string
    {
        if ($preview) {
            return '';
        }

        $name = (string) (Settings::get('site.site_name') ?: config('app.name', 'Neo'));
        $org = ['@type' => 'Organization', 'name' => (string) ($site['org_name'] ?? '') ?: $name, 'url' => url('/')];

        ($site['org_logo'] ?? '') !== '' && $org['logo'] = preg_match('#^https?://#i', (string) $site['org_logo']) ? $site['org_logo'] : url((string) $site['org_logo']);

        $same = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($site['org_same_as'] ?? '')) ?: [])));
        $same !== [] && $org['sameAs'] = $same;

        return (string) json_encode(
            ['@context' => 'https://schema.org', '@graph' => [$org, ['@type' => 'WebSite', 'name' => $name, 'url' => url('/')]]],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
