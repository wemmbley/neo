<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Neo\Information\Persistence\ORM\Model;

/**
 * Мета-теги страницы для <head>: SEO-метаданные сущности с запасными значениями (заголовок, описание, адрес).
 * Результат отдаётся в шаблоны как $seo и выводится партиалом cms::Partials.Head.
 */
final class SeoHead
{
    /**
     * @param string  $fallbackDescription описание, если мета-описание пусто (краткое описание или начало текста)
     * @param ?string $image               изображение для соцсетей
     * @param bool    $preview             предпросмотр никогда не индексируется, что бы ни стояло в SEO
     * @return array{title: string, description: string, canonical: ?string, robots: string, og_title: string, og_description: string, og_image: ?string, url: ?string}
     */
    public static function build(Model $entity, string $title, string $fallbackDescription, ?string $url, ?string $image, bool $preview): array
    {
        $seo = (new SeoMetaStore())->load($entity);
        $fallbackDescription = trim($fallbackDescription);

        return [
            'title' => $seo['seo_title'] !== '' ? $seo['seo_title'] : $title,
            'description' => $seo['seo_description'] !== '' ? $seo['seo_description'] : $fallbackDescription,
            'canonical' => $seo['seo_canonical'] !== '' ? $seo['seo_canonical'] : $url,
            'robots' => $preview ? 'noindex,nofollow' : ($seo['seo_robots'] !== '' ? $seo['seo_robots'] : 'index,follow'),
            'og_title' => $seo['seo_og_title'] !== '' ? $seo['seo_og_title'] : ($seo['seo_title'] !== '' ? $seo['seo_title'] : $title),
            'og_description' => $seo['seo_og_description'] !== '' ? $seo['seo_og_description'] : ($seo['seo_description'] !== '' ? $seo['seo_description'] : $fallbackDescription),
            'og_image' => $image,
            'url' => $url,
        ];
    }
}
