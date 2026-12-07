<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Modules\CMS\Models\Comment;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Status;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Modules\CMS\Services\ContentHealer;
use Modules\CMS\Services\Menus;
use Modules\CMS\Services\Taxonomies;
use Modules\CMS\Services\Translations;
use Modules\CMS\Support\Slugger;
use Neo\Information\Persistence\Database\Seeding\Seeder;

/**
 * Демонстрационные данные для сайта: 25 опубликованных записей с рубриками, метками и комментариями (часть переведена
 * на en и uk), страница «О нас» и главное меню. Идемпотентен: повторный запуск ничего не дублирует.
 *
 *   php cli db:seed --class="Modules\CMS\Database\Seeders\CmsDemoSeeder"
 */
final class CmsDemoSeeder extends Seeder
{
    private const POSTS = 25;

    /** @var list<array{0: string, 1: string}> заголовок, тема для текста */
    private const TOPICS = [
        ['Запуск нового блога на Neo', 'первых шагах проекта'], ['Как устроена система модулей', 'модульной архитектуре'],
        ['Декларативные миграции без боли', 'работе со схемой базы данных'], ['Админка на Compilers: быстро и без лишнего JavaScript', 'интерфейсе администратора'],
        ['Зачем нужны ревизии контента', 'истории изменений записей'], ['Приватные ссылки для предпросмотра', 'согласовании материалов'],
        ['SEO без плагинов', 'мета-тегах и карте сайта'], ['Многоязычный сайт за один вечер', 'переводах и языковых версиях'],
        ['Комментарии и защита от спама', 'модерации обсуждений'], ['Swoole: сервер, который не засыпает', 'долгоживущих процессах'],
        ['Тема Minimalism: чистая вёрстка', 'оформлении сайта'], ['Меню сайта и вложенные пункты', 'навигации по разделам'],
        ['Медиабиблиотека и конверсии изображений', 'работе с файлами'], ['Права и роли: кто что может', 'разграничении доступа'],
        ['Тестирование как привычка', 'проверке кода'], ['Кеширование без сюрпризов', 'скорости страниц'],
        ['Семантическая разметка schema.org', 'микроразметке статей'], ['Пагинация, которую любят поисковики', 'постраничной навигации'],
        ['Безопасные ссылки и редиректы 308', 'смене адресов'], ['Расписание публикаций', 'отложенной публикации'],
        ['Хлебные крошки и структура сайта', 'навигации'], ['Что нового в версии 1.0', 'релизных изменениях'],
        ['Работа с черновиками', 'редакционном процессе'], ['Импорт старого блога', 'переезде на новую платформу'],
        ['Итоги месяца', 'результатах и планах'],
    ];

    /** @var list<array{0: string, 1: string}> */
    private const CATEGORIES = [['Новости', 'novosti'], ['Технологии', 'tekhnologii'], ['Руководства', 'rukovodstva']];

    private const TAGS = ['php', 'cms', 'seo', 'swoole', 'blade', 'tailwind', 'релиз', 'советы'];

    private const COMMENTERS = ['Анна', 'Дмитрий', 'Ольга', 'Игорь', 'Мария', 'Сергей', 'Елена'];

    private const REMARKS = [
        'Отличная статья, спасибо! Давно искал именно такое объяснение.',
        'А как это ведёт себя на больших объёмах данных? Было бы интересно прочитать продолжение.',
        'Полностью согласен, у нас похожий подход работает уже второй год.',
        'Есть пара вопросов по настройке, напишу в следующем комментарии.',
        'Коротко и по делу. Сохранил в закладки.',
    ];

    public function run(): void
    {
        $categories = $this->terms(Taxonomy::CATEGORY, array_map(static fn (array $c): array => $c, self::CATEGORIES));
        $tags = $this->terms(Taxonomy::TAG, array_map(static fn (string $t): array => [$t, Slugger::slug($t) ?: $t], self::TAGS));

        $this->posts($categories, $tags);
        $about = $this->about();
        $this->menu($about, $categories);
    }

    /**
     * @param list<array{0: string, 1: string}> $rows
     * @return list<int> id терминов
     */
    private function terms(string $code, array $rows): array
    {
        $taxonomy = Taxonomy::ensure($code);
        $ids = [];

        foreach ($rows as $i => [$name, $slug]) {
            $term = Term::query()->where('taxonomy_id', (int) $taxonomy->getKey())->where('slug', $slug)->first();

            if (!$term instanceof Term) {
                $term = new Term();
                $term->forceFill(['taxonomy_id' => (int) $taxonomy->getKey(), 'name' => $name, 'slug' => $slug, 'sort' => $i])->save();
            }

            ContentHealer::heal($term);   # у рубрики и метки свой пермалинк: /category/slug, /tag/slug
            $ids[] = (int) $term->getKey();
        }

        return $ids;
    }

    /**
     * @param list<int> $categories
     * @param list<int> $tags
     */
    private function posts(array $categories, array $tags): void
    {
        $taxonomies = new Taxonomies();
        $translations = new Translations();

        foreach (array_slice(self::TOPICS, 0, self::POSTS) as $i => [$title, $about]) {
            $slug = Slugger::slug($title);

            if (Post::query()->withoutTrashed()->where('slug', $slug)->first() instanceof Post) {
                continue;
            }

            $at = date('Y-m-d H:i:s', time() - ((self::POSTS - $i) * 86400) - ($i % 5) * 3600);
            $post = new Post();
            $post->forceFill([
                'title' => $title,
                'slug' => $slug,
                'excerpt' => 'Коротко о ' . $about . ': что важно знать и с чего начать.',
                'description' => json_encode($this->doc($title, $about), JSON_UNESCAPED_UNICODE),
                'status' => Status::PUBLISHED,
                'published_at' => $at,
            ])->save();

            ContentHealer::heal($post);
            $taxonomies->sync($post, Taxonomy::CATEGORY, [$categories[$i % count($categories)]]);
            $taxonomies->sync($post, Taxonomy::TAG, [$tags[$i % count($tags)], $tags[($i + 3) % count($tags)]]);

            if ($i < 6) {
                $translations->save($post, 'en', ['title' => 'Post ' . ($i + 1) . ': ' . $this->en($i), 'excerpt' => 'A short English summary of post ' . ($i + 1) . '.', 'description' => $this->enDoc($i)]);
            }

            $i < 3 && $translations->save($post, 'uk', ['title' => 'Допис ' . ($i + 1) . ': ' . $title, 'excerpt' => 'Коротко українською про допис ' . ($i + 1) . '.']);

            $this->comments($post, $i);
        }
    }

    /** Комментарии: у большинства записей 1-4, у каждой второй есть ответ. */
    private function comments(Post $post, int $i): void
    {
        $count = 1 + ($i % 4);
        $first = null;

        for ($n = 0; $n < $count; $n++) {
            $comment = new Comment();
            $comment->forceFill([
                'commentable_type' => Post::class,
                'commentable_id' => (int) $post->getKey(),
                'parent_id' => $n === 1 && $i % 2 === 0 ? $first : null,
                'author_name' => self::COMMENTERS[($i + $n) % count(self::COMMENTERS)],
                'author_email' => 'reader' . ($i + $n) . '@example.com',
                'body' => self::REMARKS[($i + $n) % count(self::REMARKS)],
                'status' => Comment::APPROVED,
                'ip' => null,   # без адреса: демо-комментарии не должны занимать лимит по IP
            ])->save();

            $first ??= (int) $comment->getKey();
        }
    }

    /** @return array<string, mixed> документ Wysiwyg */
    private function doc(string $title, string $about): array
    {
        $p = static fn (string $text): array => ['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => $text]]];
        $h = static fn (string $text): array => ['type' => 'heading', 'tag' => 'h2', 'children' => [['type' => 'text', 'text' => $text]]];

        return ['root' => ['type' => 'root', 'children' => [
            $p('Эта запись о ' . $about . '. Материал создан сидером как пример и показывает, как выглядит обычная статья на сайте.'),
            $h('С чего начать'),
            $p('Сначала определите цель: что именно должен получить читатель. Затем разбейте тему на небольшие шаги, каждый из которых можно проверить отдельно.'),
            $p('Хороший текст отвечает на вопрос «зачем», а не только «как». Поэтому в начале стоит коротко объяснить контекст, а подробности вынести ниже.'),
            $h('Что дальше'),
            $p($title . ': это лишь введение. В следующих материалах мы разберём детали, примеры и типичные ошибки.'),
        ]]];
    }

    private function en(int $i): string
    {
        return ['Launching a new blog on Neo', 'How the module system works', 'Declarative migrations without pain', 'Admin on Compilers: fast and light', 'Why content revisions matter', 'Private preview links'][$i];
    }

    /** @return array<string, mixed> */
    private function enDoc(int $i): array
    {
        $p = static fn (string $text): array => ['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => $text]]];

        return ['root' => ['type' => 'root', 'children' => [
            $p('This is the English version of post ' . ($i + 1) . '. It is a demo text created by the seeder to show translated content.'),
            $p('Every enabled language gets its own tab in the editor and its own address with a language prefix.'),
        ]]];
    }

    private function about(): ?Page
    {
        $page = Page::query()->withoutTrashed()->where('slug', 'about')->first();

        if (!$page instanceof Page) {
            $page = new Page();
            $page->forceFill([
                'title' => 'О нас',
                'slug' => 'about',
                'template' => '',
                'excerpt' => 'Кто мы и чем занимаемся.',
                'status' => Status::PUBLISHED,
                'published_at' => date('Y-m-d H:i:s', time() - 86400 * 30),
            ])->save();
        }

        ContentHealer::heal($page);
        (new Translations())->save($page, 'en', ['title' => 'About us', 'excerpt' => 'Who we are and what we do.']);
        (new Translations())->save($page, 'uk', ['title' => 'Про нас', 'excerpt' => 'Хто ми і чим займаємося.']);

        return $page;
    }

    /** @param list<int> $categories */
    private function menu(?Page $about, array $categories): void
    {
        if (Menu::query()->where('slug', 'main')->first() instanceof Menu) {
            return;
        }

        $menu = new Menu();
        $menu->forceFill(['name' => 'Главное меню', 'slug' => 'main'])->save();

        $rows = [['title' => 'Главная', 'title_en' => 'Home', 'title_uk' => 'Головна', 'type' => 'custom', 'url' => '/']];
        $about !== null && $rows[] = ['title' => 'О нас', 'title_en' => 'About us', 'title_uk' => 'Про нас', 'type' => 'internal', 'ref' => 'page:' . (int) $about->getKey()];

        $names = ['Новости' => ['News', 'Новини'], 'Технологии' => ['Technology', 'Технології'], 'Руководства' => ['Guides', 'Посібники']];

        foreach ($categories as $id) {
            $term = Term::query()->where('id', $id)->first();

            if ($term instanceof Term) {
                [$en, $uk] = $names[$term->name] ?? [$term->name, $term->name];
                $rows[] = ['title' => $term->name, 'title_en' => $en, 'title_uk' => $uk, 'type' => 'taxonomy', 'ref' => 'term:' . $id];
                (new Translations())->save($term, 'en', ['name' => $en]);
                (new Translations())->save($term, 'uk', ['name' => $uk]);
            }
        }

        (new Menus())->saveItems($menu, $rows);
    }
}
