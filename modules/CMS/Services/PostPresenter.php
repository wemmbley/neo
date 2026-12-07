<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Support\DocRenderer;

/**
 * Данные для страницы записи (шаблон темы Blog/Post или встроенный cms::Post): готовый HTML содержимого, даты для
 * разметки schema.org, мета-теги из SEO с запасными значениями, термины, комментарии. На языке перевода заголовок,
 * краткое описание и текст берутся из перевода.
 */
final class PostPresenter
{
    /** @return array<string, mixed> */
    public function data(Post $post, bool $preview = false, ?string $locale = null): array
    {
        $locale ??= Locales::default();
        $translations = new Translations();
        $tr = $locale === Locales::default() ? [] : $translations->get($post, $locale);

        $title = trim((string) ($tr['title'] ?? '')) !== '' ? (string) $tr['title'] : $post->title;
        $excerpt = trim((string) ($tr['excerpt'] ?? '')) !== '' ? (string) $tr['excerpt'] : ($tr === [] ? trim((string) $post->excerpt) : '');
        $doc = !empty($tr['description']) ? $tr['description'] : $post->description;

        $permalink = (new PermalinkManager())->current($post);
        $path = $permalink === null ? null : PermalinkManager::url($permalink->path);
        $plain = DocRenderer::plainText($doc);
        $published = strtotime((string) ($post->publishedAt ?? $post->createdAt ?? 'now')) ?: time();
        $modified = strtotime((string) ($post->updatedAt ?? $post->publishedAt ?? 'now')) ?: $published;
        $cover = $post->getFirstMediaUrl('cover');
        $frontend = new Frontend();
        $translated = array_merge([Locales::default()], $translations->locales($post));

        return [
            'post' => $post,
            'title' => $title,
            'excerpt' => $excerpt,
            'html' => DocRenderer::render($doc),
            'cover' => $cover !== '' ? $cover : null,
            'categories' => $frontend->termsFor($post, Taxonomy::CATEGORY, $locale),
            'tags' => $frontend->termsFor($post, Taxonomy::TAG, $locale),
            'preview' => $preview,
            'comments' => $preview ? [] : (new Comments())->tree($post),
            'commentsOpen' => !$preview && (bool) (Settings::group('comments')['posts_enabled'] ?? true) && !(new CommentLocks())->isLocked($post),
            'published' => [
                'iso' => date('c', $published),
                'datetime' => date('Y-m-d H:i:s', $published),
                'text' => date('d.m.Y, H:i', $published),
            ],
            'modified' => [
                'iso' => date('c', $modified),
                'datetime' => date('Y-m-d H:i:s', $modified),
                'text' => date('d.m.Y, H:i', $modified),
            ],
            'seo' => SeoHead::build($post, $title, $excerpt !== '' ? $excerpt : mb_strimwidth($plain, 0, 160, '…'), $path, $cover !== '' ? $cover : null, $preview, $locale, $translated),
        ] + Site::data($locale, $path, $translated);
    }
}
