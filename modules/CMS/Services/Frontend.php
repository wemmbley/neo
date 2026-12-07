<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Modules\CMS\Models\Translation;
use Modules\CMS\Support\DocRenderer;
use Neo\Information\Persistence\Database\Facades\DB;

/**
 * Выборки публичной части: опубликованные записи страницами, архивы рубрик и меток.
 * «Опубликована» = статус published/scheduled и published_at уже наступил (то же правило, что Status::visible()).
 */
final class Frontend
{
    public const PER_PAGE = 10;

    /**
     * Страница записей. $termId: только записи с этим термином.
     *
     * @return array{items: list<Post>, page: int, pages: int, total: int}
     */
    public function posts(int $page = 1, ?int $termId = null, ?string $locale = null, int $perPage = self::PER_PAGE): array
    {
        $query = fn () => $this->visibleQuery($termId, $locale);
        $total = (int) $query()->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $items = [];

        foreach ($query()->orderByDesc('published_at')->orderByDesc('id')->forPage($page, $perPage)->get() as $post) {
            $items[] = $post;
        }

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** Все видимые записи (для sitemap). @return list<Post> */
    public function allPosts(): array
    {
        return [...$this->visibleQuery(null)->orderByDesc('published_at')->get()];
    }

    private function visibleQuery(?int $termId, ?string $locale = null): mixed
    {
        $query = Post::query()->withoutTrashed()
            ->whereIn('status', ['published', 'scheduled'])
            ->where('published_at', '<=', date('Y-m-d H:i:s'));

        if ($termId !== null) {
            $ids = array_map('intval', [...DB::table('termables')->where('termable_type', Post::class)->where('term_id', $termId)->pluck('termable_id')]);
            $query->whereIn('id', $ids === [] ? [0] : $ids);
        }

        # На другом языке при включённом «скрывать непереведённое» показываем только переведённые записи.
        if ($locale !== null && $locale !== Locales::default() && Locales::hideUntranslated()) {
            $ids = array_map('intval', [...Translation::query()->where('translatable_type', Post::class)->where('locale', $locale)->pluck('translatable_id')]);
            $query->whereIn('id', $ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /**
     * Карточки записей для списков: заголовок, краткое описание, адрес, дата, обложка на языке запроса.
     *
     * @param list<Post> $posts
     * @return list<array<string, mixed>>
     */
    public function cards(array $posts, string $locale): array
    {
        $translations = new Translations();
        $manager = new PermalinkManager();
        $cards = [];

        foreach ($posts as $post) {
            $tr = $locale === Locales::default() ? [] : $translations->get($post, $locale);
            ContentHealer::heal($post);
            $permalink = $manager->current($post);
            $title = trim((string) ($tr['title'] ?? '')) !== '' ? (string) $tr['title'] : $post->title;
            $excerpt = trim((string) ($tr['excerpt'] ?? '')) !== '' ? (string) $tr['excerpt'] : trim((string) $post->excerpt);
            $excerpt !== '' || $excerpt = mb_strimwidth(DocRenderer::plainText(!empty($tr['description']) ? $tr['description'] : $post->description), 0, 200, '…');
            $at = strtotime((string) ($post->publishedAt ?? $post->createdAt ?? 'now')) ?: time();
            $cover = $post->getFirstMediaUrl('cover');

            $cards[] = [
                'id' => (int) $post->getKey(),
                'title' => $title,
                'excerpt' => $excerpt,
                'url' => $permalink === null ? '#' : Locales::url(PermalinkManager::url($permalink->path), $locale),
                'cover' => $cover !== '' ? $cover : null,
                'iso' => date('c', $at),
                'text' => date('d.m.Y', $at),
                'categories' => $this->termsFor($post, Taxonomy::CATEGORY, $locale),
            ];
        }

        return $cards;
    }

    /** Термин по коду таксономии и слагу. */
    public function term(string $code, string $slug): ?Term
    {
        $taxonomy = Taxonomy::ensure($code);
        $term = Term::query()->withoutTrashed()->where('taxonomy_id', (int) $taxonomy->getKey())->where('slug', strtolower($slug))->first();

        return $term instanceof Term ? $term : null;
    }

    /**
     * Термины сущности для вывода: [['name' => .., 'url' => ..], ...] на нужном языке.
     *
     * @return list<array{name: string, url: string, slug: string}>
     */
    public function termsFor(Post $post, string $code, string $locale): array
    {
        $out = [];

        foreach ((new Taxonomies())->idsFor($post, $code) as $id) {
            $term = Term::query()->withoutTrashed()->where('id', $id)->first();

            if ($term instanceof Term) {
                $name = (string) ((new Translations())->get($term, $locale)['name'] ?? '') ?: $term->name;
                $out[] = ['name' => $name, 'slug' => $term->slug, 'url' => Locales::url('/' . $code . '/' . $term->slug, $locale)];
            }
        }

        return $out;
    }

    /** Термины, у которых есть хотя бы одна видимая запись: для sitemap и меню рубрик. @return list<Term> */
    public function usedTerms(): array
    {
        $rows = DB::table('termables')->where('termable_type', Post::class)->pluck('term_id');
        $ids = array_values(array_unique(array_map('intval', [...$rows])));

        return $ids === [] ? [] : [...Term::query()->withoutTrashed()->whereIn('id', $ids)->orderBy('name')->get()];
    }
}
