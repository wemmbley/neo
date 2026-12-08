<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Menu;
use Modules\CMS\Models\MenuItem;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Modules\CMS\Support\DocRenderer;
use Neo\Information\Persistence\ORM\Model;

/**
 * Меню сайта. В админке пункты редактируются плоским списком строк с «уровнем» (0 верхний, 1 вложенный и так далее),
 * в БД они хранятся деревом (parent_id + position). Адрес пункта вычисляется при выводе: страница, запись и термин
 * не ломаются при смене пермалинка.
 */
final class Menus
{
    /** Максимальная вложенность (уровней ниже верхнего). */
    public const MAX_DEPTH = 5;

    /**
     * Заменяет пункты меню строками формы. Уровень каждой строки не может быть больше уровня предыдущей плюс один
     * (нельзя «перепрыгнуть» уровень); родитель это ближайшая выше строка с меньшим уровнем.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function saveItems(Menu $menu, array $rows): void
    {
        MenuItem::query()->where('menu_id', (int) $menu->getKey())->delete();

        $stack = [];       // уровень => id пункта-родителя
        $positions = [];   // parent_key => следующая позиция
        $previous = -1;
        $now = date('Y-m-d H:i:s');
        $seq = 0;
        $titles = [];   // язык => порядковый номер пункта (обход сверху вниз) => название

        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));

            if ($title === '') {
                continue;
            }

            $depth = max(0, min(self::MAX_DEPTH, (int) ($row['depth'] ?? 0)));
            $depth = min($depth, $previous + 1);
            $parent = $depth === 0 ? null : ($stack[$depth - 1] ?? null);
            $key = $parent === null ? 0 : $parent;
            $positions[$key] = ($positions[$key] ?? -1) + 1;

            $type = in_array($row['type'] ?? '', MenuItem::TYPES, true) ? (string) $row['type'] : 'custom';
            $item = new MenuItem();
            $item->forceFill([
                'menu_id' => (int) $menu->getKey(),
                'parent_id' => $parent,
                'position' => $positions[$key],
                'type' => $type,
                'title' => mb_substr($title, 0, 255),
                'url' => in_array($type, ['external', 'custom'], true) ? $this->clean($row['url'] ?? null, 500) : null,
                'ref' => in_array($type, ['internal', 'taxonomy', 'resource'], true) ? $this->clean($row['ref'] ?? null, 120) : null,
                'target' => in_array($row['target'] ?? '', MenuItem::TARGETS, true) ? (string) $row['target'] : '_self',
                'css_classes' => $this->clean($row['css_classes'] ?? null, 255),
                'css_id' => $this->clean($row['css_id'] ?? null, 120),
                'icon' => $this->clean($row['icon'] ?? null, 120),
                'visibility' => in_array($row['visibility'] ?? '', MenuItem::VISIBILITY, true) ? (string) $row['visibility'] : 'all',
                'created_at' => $now,
                'updated_at' => $now,
            ])->save();

            foreach (Locales::enabled() as $code) {
                $translated = mb_substr(trim((string) ($row['title_' . $code] ?? '')), 0, 255);
                $translated !== '' && $titles[$code][(string) $seq] = $translated;
            }

            $seq++;
            $stack[$depth] = (int) $item->getKey();
            array_splice($stack, $depth + 1);
            $previous = $depth;
        }

        # Названия пунктов на языках: одна запись перевода на меню и язык, ключ это номер пункта при обходе сверху вниз.
        $translations = new Translations();

        foreach (Locales::enabled() as $code) {
            $translations->save($menu, $code, ['items' => $titles[$code] ?? []]);
        }
    }

    /**
     * Строки для формы: пункты в порядке обхода дерева с вычисленным уровнем.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Menu $menu): array
    {
        $out = [];
        $seq = 0;
        $translations = [];

        foreach (Locales::enabled() as $code) {
            $translations[$code] = (array) ((new Translations())->get($menu, $code)['items'] ?? []);
        }

        $this->walk($this->children($menu), 0, static function (MenuItem $item, int $depth) use (&$out, &$seq, $translations): void {
            $titles = [];

            foreach ($translations as $code => $map) {
                $titles['title_' . $code] = (string) ($map[(string) $seq] ?? '');
            }

            $seq++;
            $out[] = $titles + [
                'type' => $item->type, 'title' => $item->title, 'ref' => (string) $item->ref, 'url' => (string) $item->url,
                'target' => $item->target, 'depth' => $depth, 'css_classes' => (string) $item->cssClasses, 'css_id' => (string) $item->cssId,
                'icon' => (string) $item->icon, 'visibility' => $item->visibility,
            ];
        });

        return $out;
    }

    /**
     * Дерево меню для вывода: пункты с готовым url, без скрытых и без недоступных этому посетителю.
     * Пункт, который ведёт на неопубликованное или удалённое, пропускается вместе с потомками.
     *
     * @return list<array{title: string, url: string, target: string, classes: string, icon: string, active: bool, children: list<array<string, mixed>>}>
     */
    public function tree(string $slug, bool $authenticated = false, ?string $currentPath = null, ?string $locale = null): array
    {
        try {
            $menu = Menu::query()->where('slug', $slug)->first();
        } catch (\Throwable) {
            return [];   // таблицы ещё нет
        }

        if (!$menu instanceof Menu) {
            return [];
        }

        $byParent = $this->children($menu);
        $current = $currentPath === null ? null : '/' . trim($currentPath, '/');
        $locale ??= Locales::default();
        $titles = $locale === Locales::default() ? [] : (array) ((new Translations())->get($menu, $locale)['items'] ?? []);

        # Номера пунктов совпадают с обходом при сохранении (сверху вниз, вглубь), поэтому нумеруем и скрытые.
        $numbers = [];
        $n = 0;
        $number = function (int $parent) use (&$number, $byParent, &$numbers, &$n): void {
            foreach ($byParent[$parent] ?? [] as $item) {
                $numbers[(int) $item->getKey()] = $n++;
                $number((int) $item->getKey());
            }
        };
        $number(0);

        $build = function (int $parent) use (&$build, $byParent, $authenticated, $current, $titles, $numbers): array {
            $out = [];

            foreach ($byParent[$parent] ?? [] as $item) {
                if (!$this->visible($item, $authenticated)) {
                    continue;
                }

                $url = $this->resolve($item);

                if ($url === null) {
                    continue;
                }

                $children = $build((int) $item->getKey());
                $active = $current !== null && ($url === $current || ($url !== '/' && str_starts_with($current, rtrim($url, '/') . '/')));

                $out[] = [
                    'title' => (string) ($titles[(string) ($numbers[(int) $item->getKey()] ?? -1)] ?? '') ?: $item->title,
                    'url' => $url,
                    'target' => $item->target,
                    'classes' => (string) $item->cssClasses,
                    'id' => (string) $item->cssId,
                    'icon' => (string) $item->icon,
                    'active' => $active || array_filter($children, static fn (array $c): bool => $c['active']) !== [],
                    'children' => $children,
                ];
            }

            return $out;
        };

        return $build(0);
    }

    /** Адрес пункта или null, если вести некуда. */
    public function resolve(MenuItem $item): ?string
    {
        if (in_array($item->type, ['external', 'custom'], true)) {
            $url = DocRenderer::safeUrl((string) $item->url);

            return $url === null || $url === '' ? null : $url;
        }

        $ref = (string) $item->ref;
        [$kind, $id] = array_pad(explode(':', $ref, 2), 2, '');

        $entity = match ($kind) {
            'page' => Page::query()->withoutTrashed()->where('id', (int) $id)->first(),
            'post' => Post::query()->withoutTrashed()->where('id', (int) $id)->first(),
            'term' => Term::query()->withoutTrashed()->where('id', (int) $id)->first(),
            default => null,
        };

        if ($entity instanceof Model) {
            if (($entity instanceof Page || $entity instanceof Post) && !$entity->isVisible()) {
                return null;
            }

            if ($entity instanceof Term) {
                # У рубрик и меток адреса нет в таблице пермалинков: /category/{slug} и /tag/{slug}.
                $isTag = (int) $entity->taxonomyId === (int) Taxonomy::ensure(Taxonomy::TAG)->getKey();

                return '/' . ($isTag ? 'tag' : 'category') . '/' . $entity->slug;
            }

            $permalink = (new PermalinkManager())->current($entity);

            return $permalink === null ? null : PermalinkManager::url($permalink->path);
        }

        # Свои сущности: config cms.menus.resources => ['ключ' => ['label' => ..., 'items' => fn(): array, 'url' => fn(string $id): ?string]]
        $custom = (array) config('cms.menus.resources.' . $kind, []);

        if (isset($custom['url']) && is_callable($custom['url'])) {
            $url = $custom['url']($id);

            return is_string($url) && $url !== '' ? $url : null;
        }

        return null;
    }

    /**
     * Варианты для выбора цели пункта: «страница:12» => «Страница: О нас» и так далее. Свои сущности подключаются
     * через config cms.menus.resources.
     *
     * @return array<string, string>
     */
    public function refOptions(): array
    {
        $out = ['' => '—'];

        try {
            foreach (Page::query()->withoutTrashed()->orderBy('title')->limit(300)->get() as $page) {
                $out['page:' . $page->getKey()] = (string) __('cms::cms.menu.ref_page') . ': ' . $page->title;
            }

            foreach (Post::query()->withoutTrashed()->orderBy('id', 'desc')->limit(300)->get() as $post) {
                $out['post:' . $post->getKey()] = (string) __('cms::cms.menu.ref_post') . ': ' . $post->title;
            }

            $taxonomies = [];

            foreach (Taxonomy::query()->get() as $taxonomy) {
                $taxonomies[(int) $taxonomy->getKey()] = $taxonomy->code;
            }

            foreach (Term::query()->withoutTrashed()->orderBy('name')->limit(500)->get() as $term) {
                $kind = ($taxonomies[$term->taxonomyId] ?? '') === Taxonomy::TAG ? 'ref_tag' : 'ref_category';
                $out['term:' . $term->getKey()] = (string) __('cms::cms.menu.' . $kind) . ': ' . $term->name;
            }
        } catch (\Throwable) {
            # таблиц ещё нет: список остаётся пустым
        }

        foreach ((array) config('cms.menus.resources', []) as $key => $custom) {
            if (is_array($custom) && isset($custom['items']) && is_callable($custom['items'])) {
                foreach ((array) $custom['items']() as $id => $label) {
                    $out[$key . ':' . $id] = (string) ($custom['label'] ?? $key) . ': ' . $label;
                }
            }
        }

        return $out;
    }

    /** @return array<int, list<MenuItem>> пункты меню по родителю, в порядке position */
    private function children(Menu $menu): array
    {
        $byParent = [];

        foreach (MenuItem::query()->where('menu_id', (int) $menu->getKey())->orderBy('position')->orderBy('id')->get() as $item) {
            $byParent[(int) ($item->parentId ?? 0)][] = $item;
        }

        return $byParent;
    }

    /** @param array<int, list<MenuItem>> $byParent */
    private function walk(array $byParent, int $parent, \Closure $visit, int $depth = 0): void
    {
        foreach ($byParent[$parent] ?? [] as $item) {
            $visit($item, $depth);
            $this->walk($byParent, (int) $item->getKey(), $visit, $depth + 1);
        }
    }

    private function visible(MenuItem $item, bool $authenticated): bool
    {
        return match ($item->visibility) {
            'hidden' => false,
            'guests' => !$authenticated,
            'auth' => $authenticated,
            default => true,
        };
    }

    private function clean(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
