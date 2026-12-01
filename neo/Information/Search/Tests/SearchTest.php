<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Search\Exceptions\IndexNotConfiguredException;
use Neo\Information\Search\Index\Document;

function search_seed(stdClass $stack): void
{
    $stack->manager->index('posts', [
        new Document('1', 'ru', ['title' => 'Купить машину сегодня', 'content' => 'Продаётся хорошая вещь по честной цене.']),
        new Document('2', 'ru', ['title' => 'Обзор новинок', 'content' => 'Вчера купили машину, потом ещё одну машину, и машина понравилась.']),
        new Document('3', 'ru', ['title' => 'Купить автомобиль сегодня', 'content' => 'Продаётся хорошая вещь по честной цене.']),
        new Document('4', 'ru', ['title' => 'Зимние худи', 'tags' => ['одежда'], 'content' => 'Тёплые толстовки на зиму.']),
        new Document('5', 'uk', ['title' => 'Купити машину', 'content' => 'Машини з пробігом.']),
        new Document('6', 'en', ['title' => 'Running shoes', 'content' => 'He was running and connected the cables.']),
    ]);
}

function search_keys(stdClass $stack, string $text, array $languages = ['ru']): array
{
    return $stack->manager->query('posts', $text)->lang($languages)->get()->keys();
}

test('Поиск: находит слово в любой форме', function () {
    $stack = search_stack();
    search_seed($stack);

    expect(search_keys($stack, 'машинами'))->toContain('1', '2');
    expect(search_keys($stack, 'машине'))->toContain('1', '2');
});

test('Поиск: совпадение в заголовке весит больше, чем в тексте', function () {
    $stack = search_stack();
    search_seed($stack);

    # Документ 1: «машину» в заголовке. Документ 2: три раза в тексте.
    expect(search_keys($stack, 'машина')[0])->toBe('1');
});

test('Поиск: веса полей можно переопределить в запросе', function () {
    $stack = search_stack();
    search_seed($stack);

    $keys = $stack->manager->query('posts', 'машина')->lang('ru')->boost(['title' => 0, 'content' => 10])->get()->keys();

    expect($keys)->toBe(['2']);
});

test('Поиск: веса полей берутся из настроек индекса', function () {
    $stack = search_stack(['indexes' => ['posts' => ['fields' => ['title' => 1, 'content' => 50]]]]);
    search_seed($stack);

    expect(search_keys($stack, 'машина')[0])->toBe('2');
});

test('Поиск: результат ограничен языком, межъязыковый поиск включается явно', function () {
    $stack = search_stack();
    search_seed($stack);

    expect(search_keys($stack, 'машина', ['ru']))->not->toContain('5');
    expect(search_keys($stack, 'машина', ['ru', 'uk']))->toContain('1', '5');
    expect(search_keys($stack, 'машина', ['*']))->toContain('1', '5');
});

test('Поиск: язык по умолчанию это язык интерфейса, «ua» работает как украинский', function () {
    $ru = search_stack([], 'ru');
    search_seed($ru);
    expect($ru->manager->query('posts', 'машини')->get()->keys())->toContain('1');
    expect($ru->manager->query('posts', 'машини')->get()->keys())->not->toContain('5');

    $ua = search_stack([], 'ua');
    search_seed($ua);
    expect($ua->manager->query('posts', 'машини')->get()->keys())->toBe(['5']);

    $ua->lang->setLocale('en');
    expect($ua->manager->query('posts', 'running')->get()->keys())->toBe(['6']);
});

test('Поиск: синонимы находят документы с другим словом, а точное слово выше синонима', function () {
    $stack = search_stack(['synonyms' => ['ru' => [['машина', 'автомобиль']]]]);
    search_seed($stack);

    $keys = search_keys($stack, 'машина');

    expect($keys)->toContain('1', '3');
    # Документы 1 и 3 отличаются только словом в заголовке: «машину» против синонима «автомобиль».
    expect(array_search('1', $keys, true))->toBeLessThan(array_search('3', $keys, true));
});

test('Поиск: без синонимов «автомобиль» не находит «машину»', function () {
    $stack = search_stack();
    search_seed($stack);

    expect(search_keys($stack, 'автомобиль'))->toBe(['3']);
});

test('Поиск: межъязыковые синонимы работают при поиске по нескольким языкам', function () {
    $stack = search_stack(['synonyms' => ['*' => [['ru:машина', 'en:shoes']]]]);
    search_seed($stack);

    expect(search_keys($stack, 'машина', ['ru']))->not->toContain('6');
    expect(search_keys($stack, 'машина', ['ru', 'en']))->toContain('6');
});

test('Поиск: оператор and требует все слова, or достаточно любого', function () {
    $stack = search_stack();
    search_seed($stack);

    expect($stack->manager->query('posts', 'купить автомобиль')->lang('ru')->or()->get()->keys())->toContain('1', '3');
    expect($stack->manager->query('posts', 'купить автомобиль')->lang('ru')->and()->get()->keys())->toBe(['3']);
});

test('Поиск: оператор по умолчанию берётся из конфига', function () {
    $stack = search_stack(['operator' => 'and']);
    search_seed($stack);

    expect($stack->manager->query('posts', 'купить автомобиль')->lang('ru')->get()->keys())->toBe(['3']);
});

test('Поиск: страницы и общее число совпадений', function () {
    $stack = search_stack();
    search_seed($stack);

    $all = $stack->manager->query('posts', 'купить машину')->lang('ru')->limit(50)->get();
    $page = $stack->manager->query('posts', 'купить машину')->lang('ru')->page(2, 1)->get();

    expect($page->total)->toBe($all->total);
    expect($page->hits)->toHaveCount(1);
    expect($page->hits[0]->key)->toBe($all->hits[1]->key);
});

test('Поиск: пустой запрос и запрос без совпадений дают пустой результат', function () {
    $stack = search_stack();
    search_seed($stack);

    expect($stack->manager->query('posts', '')->lang('ru')->get()->isEmpty())->toBeTrue();
    expect($stack->manager->query('posts', 'квазар')->lang('ru')->get()->total)->toBe(0);
});

test('Поиск: пустой индекс не падает', function () {
    $stack = search_stack();

    expect($stack->manager->query('posts', 'машина')->lang('ru')->get()->isEmpty())->toBeTrue();
});

test('Индекс: replace заменяет все языки записи, delete и flush убирают документы', function () {
    $stack = search_stack();
    search_seed($stack);

    $stack->manager->replace('posts', '1', [new Document('1', 'ru', ['title' => 'Только про самолёты'])]);
    expect(search_keys($stack, 'машина'))->not->toContain('1');
    expect(search_keys($stack, 'самолёт'))->toBe(['1']);

    expect($stack->manager->delete('posts', '1'))->toBe(1);
    expect(search_keys($stack, 'самолёт'))->toBe([]);
    expect($stack->manager->delete('posts', '1'))->toBe(0);

    $stack->manager->flush('posts');
    expect(search_keys($stack, 'машина', ['*']))->toBe([]);
});

test('Индекс: повторная индексация документа обновляет его, а не дублирует', function () {
    $stack = search_stack();
    $stack->manager->index('posts', new Document('1', 'ru', ['title' => 'Старый заголовок']));
    $stack->manager->index('posts', new Document('1', 'ru', ['title' => 'Новый заголовок']));

    expect(search_keys($stack, 'старый'))->toBe([]);
    expect(search_keys($stack, 'новый'))->toBe(['1']);
    expect($stack->db->connection()->selectOne('select count(*) as n from search_documents')['n'])->toBe(1);
});

test('Индекс: статистика совпадает с содержимым после любых изменений', function () {
    $stack = search_stack();
    search_seed($stack);
    $stack->manager->delete('posts', '2');
    $stack->manager->replace('posts', '4', [new Document('4', 'ru', ['title' => 'Коротко'])]);

    $db = $stack->db->connection();

    foreach ($db->select('select language, count(*) as n from search_documents group by language') as $row) {
        $docs = $db->selectOne('select docs from search_stats where language = ? and field = ?', [$row['language'], '*']);

        expect($docs['docs'])->toBe($row['n']);
    }

    $titleLength = 0;

    foreach ($db->select("select lengths from search_documents where language = 'ru'") as $row) {
        $titleLength += json_decode($row['lengths'], true)['title'];
    }

    $stat = $db->selectOne("select total_len from search_stats where language = 'ru' and field = 'title'");

    expect($stat['total_len'])->toBe($titleLength);
});

test('Индекс: документ принимает список текстов в поле', function () {
    $stack = search_stack();
    $stack->manager->index('posts', new Document('1', 'ru', ['title' => 'Заметка', 'tags' => ['одежда', 'зима']]));

    expect(search_keys($stack, 'зима'))->toBe(['1']);
});

test('Индекс: неописанный индекс даёт понятную ошибку', function () {
    $stack = search_stack();

    expect(fn () => $stack->manager->query('nope', 'x')->get())->toThrow(IndexNotConfiguredException::class);
    expect(fn () => $stack->manager->index('nope', new Document('1', 'ru', [])))->toThrow(IndexNotConfiguredException::class);
});

test('Кэш: повторный запрос берётся из кэша, запись в индекс его сбрасывает', function () {
    $stack = search_stack();
    search_seed($stack);

    expect(search_keys($stack, 'самолёт'))->toBe([]);

    # Правим индекс в обход менеджера (версия не растёт): кэшированный пустой ответ остаётся.
    $term = 'ru:' . $stack->analyzer->analyze('самолёт', 'ru')[0];
    $stack->db->connection()->statement("insert into search_documents (index_id, doc_key, language, lengths) values (1, '99', 'ru', '{}')");
    $docId = (int) $stack->db->connection()->lastInsertId();
    $stack->db->connection()->statement("insert into search_postings (index_id, term, doc_id, field, tf, len) values (1, '{$term}', {$docId}, 'title', 1, 1)");
    expect(search_keys($stack, 'самолёт'))->toBe([]);

    # Запись через менеджер увеличивает версию, и ответ пересчитывается.
    $stack->manager->index('posts', new Document('100', 'ru', ['title' => 'Самолёт']));
    expect(search_keys($stack, 'самолёт'))->toContain('99', '100');
});

test('Кэш: отключается в конфиге и на отдельный запрос', function () {
    $stack = search_stack(['cache_enabled' => false]);
    search_seed($stack);
    search_keys($stack, 'машина');

    $stack->manager->index('posts', new Document('7', 'ru', ['title' => 'Ещё машина']));
    expect(search_keys($stack, 'машина'))->toContain('7');

    $cached = search_stack();
    search_seed($cached);
    $cached->manager->query('posts', 'машина')->lang('ru')->withoutCache()->get();
    $cached->db->connection()->statement("update search_documents set doc_key = 'zzz' where doc_key = '1'");

    expect($cached->manager->query('posts', 'машина')->lang('ru')->withoutCache()->get()->keys())->toContain('zzz');
});

test('Отладка: analyze показывает основы слов текущим языком', function () {
    $stack = search_stack();

    expect($stack->manager->analyze('машинами'))->toBe(['машин']);
    expect($stack->manager->analyze('running', 'en'))->toBe(['run']);
});

test('Расширение: свой стеммер подключается через менеджер', function () {
    $stack = search_stack();

    $stack->manager->stemmer(new class implements Neo\Information\Search\Contracts\StemmerContract {
        public function language(): string
        {
            return 'de';
        }

        public function stem(string $word): string
        {
            return rtrim($word, 'en');
        }
    });

    $stack->manager->index('posts', new Document('1', 'de', ['title' => 'Häusen']));

    expect($stack->manager->query('posts', 'Häus')->lang('de')->get()->keys())->toBe(['1']);
});
