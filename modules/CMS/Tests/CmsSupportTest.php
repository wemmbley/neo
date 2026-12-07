<?php

declare(strict_types=1);

use Modules\CMS\Models\Comment;
use Modules\CMS\Models\Status;
use Modules\CMS\Services\Comments;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\Revisions;
use Modules\CMS\Services\Themes;
use Modules\CMS\Support\DocRenderer;
use Modules\CMS\Support\FileNames;
use Modules\CMS\Support\Flags;
use Modules\CMS\Support\PageContext;
use Modules\CMS\Support\SeoScorer;
use Modules\CMS\Support\Slugger;

#
# Чистая логика CMS без БД: адреса, документ редактора, SEO-оценка, различия ревизий.
#

test('Slugger: кириллица (ru, uk) → латиница через дефис', function () {
    expect(Slugger::slug('Привет, Мир! Щука и ёж'))->toBe('privet-mir-shchuka-i-yozh');
    expect(Slugger::slug('Їжак і Ґанок, Європа'))->toBe('yizhak-i-ganok-yevropa');
    expect(Slugger::slug('  Hello   World -- 2026!! '))->toBe('hello-world-2026');
    expect(Slugger::slug('!!!'))->toBe('');
});

test('Slugger: длина ограничена, корректность проверяется', function () {
    expect(strlen(Slugger::slug(str_repeat('слово ', 50))) <= Slugger::MAX)->toBeTrue();
    expect(Slugger::isValid('a-b-1'))->toBeTrue();
    expect(Slugger::isValid('a--b'))->toBeFalse();
    expect(Slugger::isValid('Привет'))->toBeFalse();
});

test('PermalinkManager: путь собирается и нормализуется', function () {
    expect(PermalinkManager::path('post', 'My-Slug'))->toBe('post/my-slug');
    expect(PermalinkManager::path('/post/', 'a'))->toBe('post/a');
    expect(PermalinkManager::path('', 'about'))->toBe('about');
    expect(PermalinkManager::url('post/a'))->toBe('/post/a');
});

test('DocRenderer: документ редактора превращается в безопасный HTML', function () {
    $doc = ['root' => ['type' => 'root', 'children' => [
        ['type' => 'heading', 'tag' => 'h3', 'children' => [['type' => 'text', 'text' => 'Заг <b>']]],
        ['type' => 'paragraph', 'align' => 'center', 'children' => [
            ['type' => 'text', 'text' => 'жирный', 'format' => ['bold', 'italic']],
            ['type' => 'linebreak'],
            ['type' => 'link', 'url' => 'javascript:alert(1)', 'children' => [['type' => 'text', 'text' => 'x']]],
            ['type' => 'link', 'url' => 'https://a.b/?q=1&r=2', 'children' => [['type' => 'text', 'text' => 'ok']]],
        ]],
        ['type' => 'paragraph', 'children' => []],
    ]]];

    expect(DocRenderer::render($doc))->toBe('<h3>Заг &lt;b&gt;</h3><p style="text-align:center"><em><strong>жирный</strong></em><br>x<a href="https://a.b/?q=1&amp;r=2" rel="noopener noreferrer">ok</a></p><p><br></p>');
    expect(DocRenderer::render(json_encode($doc)))->toBe(DocRenderer::render($doc));
    expect(DocRenderer::render('не json'))->toBe('');
    expect(DocRenderer::render(null))->toBe('');
    expect(DocRenderer::wordCount($doc))->toBe(4);
});

test('SeoScorer: оценка по правилам, цвет полосы', function () {
    $full = ['seo_title' => str_repeat('a', 40), 'seo_description' => str_repeat('b', 100), 'seo_og_title' => 'x', 'seo_og_description' => 'y', 'seo_robots' => 'index,follow', 'slug' => 'ok', 'words' => 500];

    expect(SeoScorer::score($full)['score'])->toBe(100);
    expect(SeoScorer::score($full)['level'])->toBe('good');
    expect(SeoScorer::score([])['score'])->toBe(10);   // пустая запись: открыта для индексации, больше ничего

    $fallback = $full;
    $fallback['seo_title'] = '';
    $fallback['title'] = str_repeat('t', 20);          // без SEO-заголовка берётся заголовок записи, 20 символов: мягкая зона
    expect(SeoScorer::score($fallback)['score'])->toBe(87);

    $noindex = $full;
    $noindex['seo_robots'] = 'noindex,follow';
    expect(SeoScorer::score($noindex)['score'])->toBe(90);

    // У термина нет текста: проверка «content» пропускается, максимум остаётся 100.
    $noText = $full;
    unset($noText['words']);
    expect(SeoScorer::score($noText, ['content'])['score'])->toBe(100);
    expect(count(SeoScorer::score($noText, ['content'])['checks']))->toBe(6);

    expect(SeoScorer::level(39))->toBe('bad');
    expect(SeoScorer::level(69))->toBe('mid');
});

test('Revisions::diff: только изменившиеся поля из списка', function () {
    $diff = Revisions::diff(['title' => 'A', 'slug' => 's', 'status' => 'draft'], ['title' => 'B', 'slug' => 's', 'status' => 'published'], ['title', 'slug']);

    expect(array_keys($diff))->toBe(['title']);
    expect($diff['title'])->toBe(['old' => 'A', 'new' => 'B']);
    expect(Revisions::diff(['a' => null], ['a' => ''], ['a']))->toBe([]);
});

test('Status::visible: опубликованное видно, запланированное только когда наступила дата', function () {
    $now = strtotime('2026-12-10 12:00:00');

    expect(Status::visible('published', '2026-12-01 10:00:00', $now))->toBeTrue();
    expect(Status::visible('published', null, $now))->toBeTrue();
    expect(Status::visible('published', '2026-12-20 10:00:00', $now))->toBeFalse();
    expect(Status::visible('scheduled', '2026-12-20 10:00:00', $now))->toBeFalse();
    expect(Status::visible('scheduled', '2026-12-10 11:59:00', $now))->toBeTrue();
    expect(Status::visible('scheduled', null, $now))->toBeFalse();
    expect(Status::visible('draft', '2026-12-01 10:00:00', $now))->toBeFalse();
    expect(Status::visible('archived', '2026-12-01 10:00:00', $now))->toBeFalse();
});

test('Themes::validTemplate: имя Blade-файла только с заглавной буквы, без путей', function () {
    expect(Themes::validTemplate('About'))->toBeTrue();
    expect(Themes::validTemplate('ONas2'))->toBeTrue();
    expect(Themes::validTemplate('about'))->toBeFalse();
    expect(Themes::validTemplate('../Secret'))->toBeFalse();
    expect(Themes::validTemplate('About/../X'))->toBeFalse();
    expect(Themes::validTemplate('About.blade'))->toBeFalse();
    expect(Themes::validTemplate(''))->toBeFalse();
    expect(Themes::validTemplate(str_repeat('A', 101)))->toBeFalse();
});

test('PageContext: поля как свойства, отсутствующее поле даёт null, документ рендерится в HTML', function () {
    $doc = ['root' => ['type' => 'root', 'children' => [['type' => 'paragraph', 'children' => [['type' => 'text', 'text' => 'Привет']]]]]];
    $page = new PageContext(['title' => 'О нас', 'content' => $doc, 'seo_title' => 'SEO']);

    expect($page->title)->toBe('О нас');
    expect($page['seo_title'])->toBe('SEO');
    expect($page->missing === null)->toBeTrue();
    expect(isset($page->title))->toBeTrue();
    expect(isset($page->missing))->toBeFalse();
    expect($page->get('missing', 'x'))->toBe('x');
    expect($page->html('content'))->toBe('<p>Привет</p>');
    expect($page->html('nope'))->toBe('');
});

test('Comments::initialStatus: модерация по настройкам', function () {
    $comments = new Comments();
    $user = new class {
        public function getKey(): int
        {
            return 7;
        }
    };

    // Модерация всех комментариев сильнее всего, даже для зарегистрированных.
    expect($comments->initialStatus(['moderate_all' => true, 'auto_approve_registered' => true], $user, 'a@b.co'))->toBe('pending');
    // Зарегистрированный публикуется сразу, если так включено.
    expect($comments->initialStatus(['moderate_all' => false, 'auto_approve_registered' => true], $user, 'a@b.co'))->toBe('approved');
    // Всё отключено: комментарий публикуется сразу.
    expect($comments->initialStatus(['moderate_all' => false, 'auto_approve_registered' => false, 'moderate_first' => false], null, 'a@b.co'))->toBe('approved');
});

test('Comment: набор статусов', function () {
    expect(Comment::STATUSES)->toBe(['pending', 'approved', 'rejected', 'spam', 'trash']);
});

test('FileNames: имена файлов и папок, запрещённые расширения', function () {
    expect(FileNames::fileError('photo.jpg'))->toBe(null);
    expect(FileNames::fileError('my file (1).PNG'))->toBe(null);
    expect(FileNames::fileError(''))->toBe('empty');
    expect(FileNames::fileError(str_repeat('a', 151)))->toBe('long');
    expect(FileNames::fileError('a/b.jpg'))->toBe('chars');
    expect(FileNames::fileError('a\\b.jpg'))->toBe('chars');
    expect(FileNames::fileError('a:b.jpg'))->toBe('chars');
    expect(FileNames::fileError('.htaccess'))->toBe('dot');
    expect(FileNames::fileError('name.'))->toBe('dot');
    expect(FileNames::fileError('shell.php'))->toBe('denied');
    expect(FileNames::fileError('shell.PHP'))->toBe('denied');
    expect(FileNames::fileError('shell.php.jpg'))->toBe('denied');
    expect(FileNames::fileError('setup.exe'))->toBe('denied');
    expect(FileNames::folderError('Фото 2026'))->toBe(null);
    expect(FileNames::folderError('a/b'))->toBe('chars');
    expect(FileNames::folderError('..'))->toBe('dot');
    expect(FileNames::split('archive.tar.gz'))->toBe(['archive.tar', 'gz']);
    expect(FileNames::split('README'))->toBe(['README', '']);
    expect(FileNames::split('.env'))->toBe(['.env', '']);
});

test('Flags: svg флага, неизвестный код даёт плашку с кодом, подпись экранируется', function () {
    expect(Flags::has('ua'))->toBeTrue();
    expect(Flags::has('xx'))->toBeFalse();
    expect(Flags::svg('ua', 'h-3', 'Українська'))->toContain('<svg', 'aria-label="Українська"', '#0057b7');
    expect(Flags::svg('xx'))->toContain('>XX</text>');
    expect(Flags::svg('ua', 'a', '"><script>'))->not->toContain('<script>');
});

test('Revisions::diff: массивы (документ редактора) сравниваются без ошибок и не копируются в ревизию', function () {
    $doc = ['root' => ['children' => [['type' => 'text', 'text' => 'a']]]];
    $other = ['root' => ['children' => [['type' => 'text', 'text' => 'b']]]];

    expect(Revisions::diff(['d' => $doc], ['d' => $doc], ['d']))->toBe([]);
    expect(Revisions::diff(['d' => $doc], ['d' => $other], ['d']))->toBe(['d' => ['old' => null, 'new' => null]]);
});
