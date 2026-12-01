<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Search\Analysis\StemmerRegistry;
use Neo\Information\Search\Analysis\Stemmers\EnglishStemmer;
use Neo\Information\Search\Analysis\Stemmers\IdentityStemmer;
use Neo\Information\Search\Analysis\Stemmers\RussianStemmer;
use Neo\Information\Search\Analysis\Stemmers\UkrainianStemmer;
use Neo\Information\Search\Contracts\StemmerContract;
use Neo\Information\Search\Exceptions\SearchException;

test('Russian: падежи слова «машина» сходятся в одну основу', function () {
    $stemmer = new RussianStemmer();

    foreach (['машины', 'машиной', 'машинах', 'машинами', 'машину', 'машине', 'машина'] as $form) {
        expect($stemmer->stem($form))->toBe('машин');
    }
});

test('Russian: совпадает с эталонными словарями Snowball', function () {
    $stemmer = new RussianStemmer();

    expect($stemmer->stem('абиссинию'))->toBe('абиссин');
    expect($stemmer->stem('абонемента'))->toBe('абонемент');
    expect($stemmer->stem('ёлка'))->toBe($stemmer->stem('елка'));
});

test('English: совпадает с эталонными словарями Snowball', function () {
    $stemmer = new EnglishStemmer();

    $expected = [
        'running' => 'run', 'connected' => 'connect', 'connection' => 'connect', 'connections' => 'connect',
        'added' => 'add', 'agreement' => 'agreement', 'apologists' => 'apolog', 'dying' => 'die',
        'generously' => 'generous', 'communism' => 'communism', 'skies' => 'sky', 'news' => 'news',
    ];

    foreach ($expected as $word => $stem) {
        expect($stemmer->stem($word))->toBe($stem);
    }
});

test('English: connectedness остаётся отдельным от connect', function () {
    $stemmer = new EnglishStemmer();

    expect($stemmer->stem('connectedness'))->toBe('connected');
    expect($stemmer->stem('connectedness'))->not->toBe($stemmer->stem('connect'));
});

test('Ukrainian: формы одного слова сходятся в одну основу', function () {
    $stemmer = new UkrainianStemmer();

    $families = [
        ['машина', 'машини', 'машині', 'машину', 'машиною', 'машин'],
        ['читати', 'читав', 'читала', 'читаю', 'читає', 'читатиму', 'читають'],
        ['стіл', 'стола', 'столи', 'столом', 'столів'],
        ['кінь', 'коня', 'коні', 'конем'],
        ['великий', 'великого', 'великому', 'великим', 'великі'],
        ['купувати', 'купую', 'купував', 'купуємо'],
    ];

    foreach ($families as $forms) {
        $stems = array_unique(array_map($stemmer->stem(...), $forms));

        expect($stems)->toHaveCount(1);
    }
});

test('Ukrainian: апостроф не важен, ґ приводится к г', function () {
    $stemmer = new UkrainianStemmer();

    expect($stemmer->stem("п'ять"))->toBe($stemmer->stem('пять'));
    expect($stemmer->stem('п’ять'))->toBe($stemmer->stem('пять'));
    expect($stemmer->stem('ґанок'))->toBe($stemmer->stem('ганок'));
});

test('Ukrainian: короткие слова не обрезаются до пустоты', function () {
    $stemmer = new UkrainianStemmer();

    foreach (['я', 'на', 'ліс', 'дім', 'рік'] as $word) {
        expect($stemmer->stem($word))->not->toBeEmpty();
    }
});

test('Реестр: локали приводятся к языку, «ua» ведёт на «uk»', function () {
    $registry = search_registry();

    expect($registry->normalize('RU'))->toBe('ru');
    expect($registry->normalize('ru_RU'))->toBe('ru');
    expect($registry->normalize('en-GB'))->toBe('en');
    expect($registry->normalize('ua'))->toBe('uk');
    expect($registry->has('ua'))->toBeTrue();
    expect($registry->languages())->toContain('ru', 'uk', 'en');
});

test('Реестр: язык без стеммера работает по точным формам', function () {
    $registry = search_registry();

    expect($registry->has('de'))->toBeFalse();
    expect($registry->for('de'))->toBeInstanceOf(IdentityStemmer::class);
    expect($registry->stem('de', 'häuser'))->toBe('häuser');
});

test('Реестр: свой стеммер подключается без правки ядра и заменяет встроенный', function () {
    $registry = search_registry();

    $registry->register(new class implements StemmerContract {
        public function language(): string
        {
            return 'de';
        }

        public function stem(string $word): string
        {
            return rtrim($word, 'en');
        }
    });

    expect($registry->stem('de', 'häusen'))->toBe('häus');

    $registry->register(new class implements StemmerContract {
        public function language(): string
        {
            return 'ru';
        }

        public function stem(string $word): string
        {
            return 'X';
        }
    });

    expect($registry->stem('ru', 'машины'))->toBe('X');
});

test('Реестр: ленивый стеммер создаётся один раз и только при использовании', function () {
    $registry = new StemmerRegistry();
    $created = 0;

    $registry->register(function () use (&$created) {
        $created++;

        return new EnglishStemmer();
    }, 'en');

    expect($created)->toBe(0);

    $registry->stem('en', 'running');
    $registry->stem('en', 'connected');

    expect($created)->toBe(1);
});

test('Реестр: ленивому стеммеру обязателен язык', function () {
    expect(fn () => (new StemmerRegistry())->register(fn () => new EnglishStemmer()))->toThrow(SearchException::class);
});

test('Реестр: кэш основ не вызывает стеммер повторно и ограничен по размеру', function () {
    $calls = 0;

    $counting = new class($calls) implements StemmerContract {
        public function __construct(private int &$calls) {}

        public function language(): string
        {
            return 'xx';
        }

        public function stem(string $word): string
        {
            $this->calls++;

            return $word;
        }
    };

    $registry = (new StemmerRegistry(3))->register($counting);

    $registry->stem('xx', 'a');
    $registry->stem('xx', 'a');
    $registry->stem('xx', 'a');
    expect($calls)->toBe(1);

    $registry->stem('xx', 'b');
    $registry->stem('xx', 'c');
    $registry->stem('xx', 'd');
    expect($calls)->toBe(4);

    # Лимит 3 достигнут: кэш сброшен, «a» считается заново.
    $registry->stem('xx', 'a');
    expect($calls)->toBe(5);
});

test('Реестр: подключение стеммера сбрасывает кэш основ и меняет отпечаток', function () {
    $registry = search_registry();
    $before = $registry->signature();

    expect($registry->stem('ru', 'машины'))->toBe('машин');

    $registry->register(new class implements StemmerContract {
        public function language(): string
        {
            return 'ru';
        }

        public function stem(string $word): string
        {
            return 'Y';
        }
    });

    expect($registry->stem('ru', 'машины'))->toBe('Y');
    expect($registry->signature())->not->toBe($before);
});
