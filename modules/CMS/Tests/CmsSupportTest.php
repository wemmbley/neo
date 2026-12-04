<?php

declare(strict_types=1);

use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\Revisions;
use Modules\CMS\Support\DocRenderer;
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
