<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Analysis\Tokenizer;

test('Tokenizer: регистр, пунктуация, апострофы и дефисы', function () {
    $tokens = (new Tokenizer())->tokenize("Привіт, СВІТЕ! It's 42-й раз: п’ять");

    expect($tokens)->toBe(['привіт', 'світе', "it's", '42', 'й', 'раз', "п'ять"]);
});

test('Tokenizer: пустой текст и текст без слов', function () {
    expect((new Tokenizer())->tokenize(''))->toBe([]);
    expect((new Tokenizer())->tokenize('... --- !!!'))->toBe([]);
});

test('Tokenizer: слишком длинные «слова» обрезаются', function () {
    $tokens = (new Tokenizer(10))->tokenize(str_repeat('ж', 50));

    expect($tokens)->toBe([str_repeat('ж', 10)]);
});

test('Analyzer: слова приводятся к основам языка, стоп-слова отбрасываются', function () {
    $analyzer = search_analyzer();

    expect($analyzer->analyze('И в машины', 'ru'))->toBe(['машин']);
    expect($analyzer->analyze('Running and connected', 'en'))->toBe(['run', 'connect']);
});

test('Analyzer: запрос из одних стоп-слов не пустеет', function () {
    expect(search_analyzer()->analyze('что это', 'ru'))->toHaveCount(2);
});

test('Analyzer: локаль нормализуется (ua → uk)', function () {
    $analyzer = search_analyzer();

    expect($analyzer->analyze('машини', 'ua'))->toBe($analyzer->analyze('машини', 'uk'));
});

test('Analyzer: частоты основ и длина текста', function () {
    [$frequencies, $length] = search_analyzer()->frequencies('Машина, машины и машинами. Бег', 'ru');

    expect($frequencies)->toBe(['машин' => 3, 'бег' => 1]);
    expect($length)->toBe(4);
});

test('Analyzer: термины запроса для нескольких языков получают префикс языка', function () {
    $terms = search_analyzer()->queryTerms('машина', ['ru', 'uk']);

    expect($terms)->toBe([['ru:машин', 'uk:машин']]);
});

test('Analyzer: слово пропускается как стоп-слово, только если оно стоп-слово во всех языках', function () {
    $analyzer = search_analyzer();

    # «і» стоп-слово украинского, но не русского: при поиске в обоих языках остаётся.
    expect($analyzer->queryTerms('і дім', ['uk']))->toHaveCount(1);
    expect($analyzer->queryTerms('і дім', ['ru', 'uk']))->toHaveCount(2);
});

test('Analyzer: ключ термина', function () {
    expect(Analyzer::termKey('ru', 'машин'))->toBe('ru:машин');
});
