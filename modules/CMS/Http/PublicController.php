<?php

declare(strict_types=1);

namespace Modules\CMS\Http;

use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Modules\CMS\Services\Adminbar;
use Modules\CMS\Services\ContentHealer;
use Modules\CMS\Services\Frontend;
use Modules\CMS\Services\Locales;
use Modules\CMS\Services\PagePresenter;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\PostPresenter;
use Modules\CMS\Services\PreviewLinks;
use Modules\CMS\Services\SeoHead;
use Modules\CMS\Services\Settings;
use Modules\CMS\Services\Site;
use Modules\CMS\Services\Themes;
use Modules\CMS\Services\Translations;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Публичный сайт. Адреса (мастер-язык без префикса, остальные включённые языки с префиксом /en):
 *
 *   /                   главная: лента записей по 10 (?page=2)
 *   /post/{slug}        запись
 *   /category/{slug}    архив рубрики, /tag/{slug} архив метки
 *   /{slug}             страница в корне
 *   /preview/{token}    приватная ссылка (любой статус, noindex)
 *
 * Старый адрес сущности отвечает 308 на актуальный; неопубликованное и непереведённое (если включено «скрывать
 * непереведённое») отдаёт 404. Сущность без пермалинка или без Blade-файла страницы достраивается на месте (ContentHealer),
 * поэтому созданное любым способом открывается. Всё лишнее достаётся fallback-маршруту, поэтому маршруты приложения всегда сильнее.
 */
final class PublicController
{
    public function __construct(
        private readonly PermalinkManager $permalinks,
        private readonly PreviewLinks $previews,
        private readonly PostPresenter $posts,
        private readonly PagePresenter $pages,
        private readonly Frontend $frontend,
    ) {}

    /** Главная мастер-языка (подключается из src/UI/Routes/web.php через cms_home()). */
    public function home(Request $request): mixed
    {
        return $this->dispatch($request, '');
    }

    public function post(Request $request, string $slug): mixed
    {
        return $this->dispatch($request, PostResource::PREFIX . '/' . $slug);
    }

    /** Всё, что не совпало с другими маршрутами. Не нашли: страница 404 темы. */
    public function fallback(Request $request, string $fallbackPlaceholder = ''): mixed
    {
        return $this->dispatch($request, $request->path());
    }

    public function preview(Request $request, string $token): mixed
    {
        $row = $this->previews->resolve($token);

        abort_if($row === null, 404);

        $entity = match ($row->previewableType) {
            Post::class => Post::query()->withoutTrashed()->where('id', $row->previewableId)->first(),
            Page::class => Page::query()->withoutTrashed()->where('id', $row->previewableId)->first(),
            default => null,
        };

        abort_if($entity === null, 404);

        $locale = strtolower((string) $request->input('lang', ''));
        $locale = Locales::isEnabled($locale) ? $locale : Locales::default();
        Locales::use($locale);

        return response(
            $this->render($entity, true, $locale),
            200,
            ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'],
        );
    }

    private function dispatch(Request $request, string $path): mixed
    {
        [$locale, $rest] = Locales::split($path);
        Locales::use($locale);
        $rest = trim($rest, '/');

        if ($rest === '') {
            return $this->listing($request, $locale, null);
        }

        if (preg_match('#^(category|tag)/([^/]+)$#i', $rest, $m) === 1) {
            $term = $this->frontend->term(strtolower($m[1]), rawurldecode($m[2]));

            # Нет такой рубрики или метки: возможно, у неё сменился адрес, тогда старый ведёт 308 на новый.
            return $term === null ? $this->resolve($rest, $locale) : $this->listing($request, $locale, $term, strtolower($m[1]));
        }

        return $this->resolve($rest, $locale);
    }

    /** Лента записей: главная или архив термина. */
    private function listing(Request $request, string $locale, ?Term $term, string $kind = ''): mixed
    {
        $translations = new Translations();
        $termName = null;

        if ($term !== null) {
            $termName = trim((string) ($translations->get($term, $locale)['name'] ?? '')) ?: $term->name;

            if ($locale !== Locales::default() && Locales::hideUntranslated() && $termName === $term->name && !$translations->exists($term, $locale, 'name')) {
                return $this->notFound($locale);
            }
        }

        $requested = max(1, (int) $request->input('page', 1));
        $page = $this->frontend->posts($requested, $term === null ? null : (int) $term->getKey(), $locale);

        # Страница за пределами ленты (?page=99) не существует: не плодим пустые адреса для поисковика.
        if ($requested > $page['pages'] && $requested > 1) {
            return $this->notFound($locale);
        }

        $path = $term === null ? '/' : '/' . $kind . '/' . $term->slug;
        $site = Site::data($locale, $path, $term === null ? [] : $this->termLocales($term, $translations));
        $title = $termName ?? ($site['tagline'] !== '' ? $site['siteName'] . ' — ' . $site['tagline'] : $site['siteName']);
        $description = $term !== null ? trim((string) $term->description) : (string) Settings::get('site.description', '');
        $suffix = $page['page'] > 1 ? ' (' . sprintf((string) __('cms::cms.theme.page_of'), $page['page'], $page['pages']) . ')' : '';
        $seo = SeoHead::plain($title . $suffix, $description, $path, $locale, [], 'website');

        # Вторая и дальнейшие страницы ленты: canonical на саму страницу (rel prev/next поисковики не используют).
        if ($page['page'] > 1) {
            $seo['canonical'] = rtrim((string) $seo['canonical'], '/') . '?page=' . $page['page'];
        }

        $base = Locales::url($path, $locale);

        return response(Adminbar::inject((string) view(Themes::indexView(), [
            'title' => $termName ?? $site['siteName'],
            'term' => $term,
            'termKind' => $kind,
            'termName' => $termName,
            'description' => $description,
            'posts' => $this->frontend->cards($page['items'], $locale),
            'pagination' => $page + ['base' => $base, 'prev' => $page['page'] > 1 ? $base . ($page['page'] > 2 ? '?page=' . ($page['page'] - 1) : '') : null, 'next' => $page['page'] < $page['pages'] ? $base . '?page=' . ($page['page'] + 1) : null],
            'preview' => false,
            'seo' => $seo,
        ] + $site)));
    }

    /** @return list<string> */
    private function termLocales(Term $term, Translations $translations): array
    {
        return array_merge([Locales::default()], $translations->locales($term, 'name'));
    }

    /** Находит сущность по адресу (любому, в том числе старому) и отдаёт страницу или 308 на актуальный адрес. */
    private function resolve(string $path, string $locale): mixed
    {
        $found = $this->permalinks->find($path) ?? $this->healByPath($path);

        if ($found === null) {
            return $this->notFound($locale);
        }

        $entity = match ($found->permalinkableType) {
            Post::class => Post::query()->withoutTrashed()->where('id', $found->permalinkableId)->first(),
            Page::class => Page::query()->withoutTrashed()->where('id', $found->permalinkableId)->first(),
            Term::class => Term::query()->withoutTrashed()->where('id', $found->permalinkableId)->first(),
            default => null,
        };

        if ($entity instanceof Term) {
            $current = $found->isCurrent ? null : $this->permalinks->current($entity);

            return $current === null ? $this->notFound($locale) : redirect(Locales::url(PermalinkManager::url($current->path), $locale), 308);
        }

        if (!$entity instanceof Model || !$entity->isVisible()) {
            return $this->notFound($locale);
        }

        if ($locale !== Locales::default() && Locales::hideUntranslated() && !(new Translations())->exists($entity, $locale)) {
            return $this->notFound($locale);
        }

        if (!$found->isCurrent) {
            $current = $this->permalinks->current($entity);

            if ($current === null) {
                return $this->notFound($locale);
            }

            # 308 сохраняет метод запроса и говорит поисковику, что адрес сменился насовсем.
            return redirect(Locales::url(PermalinkManager::url($current->path), $locale), 308);
        }

        return response($this->render($entity, false, $locale));
    }

    /**
     * Адреса нет в таблице, но опубликованная сущность с таким слагом есть (создана мимо админки или до обновления):
     * закрепляем адрес и отвечаем как обычно.
     */
    private function healByPath(string $path): ?\Modules\CMS\Models\Permalink
    {
        $isPost = str_starts_with($path, PostResource::PREFIX . '/');
        $slug = $isPost ? substr($path, strlen(PostResource::PREFIX) + 1) : $path;

        if ($slug === '' || str_contains($slug, '/')) {
            return null;
        }

        $entity = $isPost
            ? Post::query()->withoutTrashed()->where('slug', $slug)->first()
            : Page::query()->withoutTrashed()->where('slug', $slug)->first();

        if (!$entity instanceof Model || !$entity->isVisible() || ContentHealer::heal($entity) === null) {
            return null;
        }

        return $this->permalinks->find($path);
    }

    private function render(Post|Page $entity, bool $preview, string $locale): string
    {
        if ($entity instanceof Post) {
            ContentHealer::heal($entity);

            return Adminbar::inject((string) view(Themes::postView(), $this->posts->data($entity, $preview, $locale)), $entity);
        }

        ContentHealer::heal($entity);

        abort_if(!Themes::exists($entity->template), 404);

        return Adminbar::inject((string) view(Themes::viewName($entity->template), $this->pages->data($entity, $preview, $locale)), $entity);
    }

    /** Страница 404 темы (Layout/NotFound), а без неё встроенная. Статус 404, noindex. */
    private function notFound(string $locale): mixed
    {
        $site = Site::data($locale, null);
        $seo = SeoHead::plain((string) __('cms::cms.theme.not_found'), '', null, $locale, [], 'website', null, true);

        return response(
            (string) view(Themes::notFoundView(), ['title' => (string) __('cms::cms.theme.not_found'), 'seo' => $seo, 'preview' => false] + $site),
            404,
            ['X-Robots-Tag' => 'noindex'],
        );
    }
}
