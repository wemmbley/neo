<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Support\DocRenderer;

/**
 * Данные для страницы записи (шаблон cms::Post): готовый HTML содержимого, даты для разметки schema.org
 * и мета-теги из SEO с запасными значениями (заголовок, краткое описание, начало текста).
 */
final class PostPresenter
{
    /** @return array<string, mixed> */
    public function data(Post $post, bool $preview = false): array
    {
        $permalink = (new PermalinkManager())->current($post);
        $url = $permalink === null ? null : url(PermalinkManager::url($permalink->path));
        $plain = DocRenderer::plainText($post->description);
        $excerpt = trim((string) $post->excerpt);
        $published = strtotime((string) ($post->publishedAt ?? $post->createdAt ?? 'now')) ?: time();
        $modified = strtotime((string) ($post->updatedAt ?? $post->publishedAt ?? 'now')) ?: $published;
        $cover = $post->getFirstMediaUrl('cover');
        $taxonomies = new Taxonomies();

        return [
            'post' => $post,
            'title' => $post->title,
            'html' => DocRenderer::render($post->description),
            'cover' => $cover !== '' ? $cover : null,
            'categories' => $this->terms($taxonomies, $post, Taxonomy::CATEGORY),
            'tags' => $this->terms($taxonomies, $post, Taxonomy::TAG),
            'preview' => $preview,
            'siteName' => (string) config('app.name', 'Neo'),
            'published' => [
                'iso' => date('c', $published),
                'datetime' => date('Y-m-d H:i:s', $published),
                'text' => date('d.m.Y, H:i T', $published),
            ],
            'modified' => [
                'iso' => date('c', $modified),
                'datetime' => date('Y-m-d H:i:s', $modified),
                'text' => date('d.m.Y, H:i T', $modified),
            ],
            'seo' => SeoHead::build($post, $post->title, $excerpt !== '' ? $excerpt : mb_strimwidth($plain, 0, 160, '…'), $url, $cover !== '' ? $cover : null, $preview),
        ];
    }

    /**
     * @return list<string> названия терминов
     */
    private function terms(Taxonomies $taxonomies, Post $post, string $code): array
    {
        return $taxonomies->namesFor($post, $code);
    }
}
