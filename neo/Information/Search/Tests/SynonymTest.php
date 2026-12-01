<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Contracts\SynonymSourceContract;
use Neo\Information\Search\Synonyms\ArraySynonymSource;
use Neo\Information\Search\Synonyms\SynonymCompiler;
use Neo\Information\Search\Synonyms\SynonymMap;
use Neo\Information\Search\Synonyms\SynonymRegistry;

function syn_term(Analyzer $analyzer, string $language, string $word): string
{
    return Analyzer::termKey($language, $analyzer->analyze($word, $language)[0]);
}

test('Синонимы: слова группы становятся взаимными вариантами', function () {
    $analyzer = search_analyzer();
    $map = (new SynonymCompiler($analyzer))->compile([
        new ArraySynonymSource(['ru' => [['машина', 'автомобиль', 'авто']]]),
    ]);

    $car = syn_term($analyzer, 'ru', 'машина');
    $auto = syn_term($analyzer, 'ru', 'автомобиль');

    expect($map->variants($car))->toContain($auto, syn_term($analyzer, 'ru', 'авто'));
    expect($map->variants($auto))->toContain($car);
    expect($map->variants($car))->not->toContain($car);
});

test('Синонимы: формы, которые стеммер склеивает, перечислять не нужно', function () {
    $analyzer = search_analyzer();
    $map = (new SynonymCompiler($analyzer))->compile([
        new ArraySynonymSource(['ru' => [['худи', 'толстовками']]]),
    ]);

    expect($map->variants(syn_term($analyzer, 'ru', 'худи')))->toContain(syn_term($analyzer, 'ru', 'толстовка'));
});

test('Синонимы: межъязыковая группа связывает слова разных языков', function () {
    $analyzer = search_analyzer();
    $map = (new SynonymCompiler($analyzer))->compile([
        new ArraySynonymSource(['*' => [['ru:машина', 'uk:машина', 'en:car']]]),
    ]);

    $variants = $map->variants(syn_term($analyzer, 'ru', 'машина'));

    expect($variants)->toContain('en:car', syn_term($analyzer, 'uk', 'машина'));
});

test('Синонимы: многословные записи и записи без языка пропускаются', function () {
    $analyzer = search_analyzer();
    $map = (new SynonymCompiler($analyzer))->compile([
        new ArraySynonymSource([
            'ru' => [['жёсткий диск', 'hdd', 'винчестер']],
            '*' => [['машина', 'en:car']],
        ]),
    ]);

    expect($map->skipped())->toContain('жёсткий диск', 'машина');
    expect($map->variants(syn_term($analyzer, 'ru', 'hdd')))->toContain(syn_term($analyzer, 'ru', 'винчестер'));
});

test('Синонимы: группа из одного слова ничего не даёт', function () {
    $analyzer = search_analyzer();
    $map = (new SynonymCompiler($analyzer))->compile([new ArraySynonymSource(['ru' => [['машина', 'машины']]])]);

    expect($map->isEmpty())->toBeTrue();
});

test('Синонимы: карта переживает запись в кэш и отпечаток зависит от содержимого', function () {
    $analyzer = search_analyzer();
    $compiler = new SynonymCompiler($analyzer);

    $a = $compiler->compile([new ArraySynonymSource(['ru' => [['машина', 'автомобиль']]])]);
    $b = $compiler->compile([new ArraySynonymSource(['ru' => [['худи', 'толстовка']]])]);

    expect(SynonymMap::fromArray($a->toArray())->variants(syn_term($analyzer, 'ru', 'машина')))
        ->toBe($a->variants(syn_term($analyzer, 'ru', 'машина')));
    expect($a->fingerprint)->not->toBe($b->fingerprint);
});

test('Синонимы: компиляция кэшируется и пересчитывается при смене версии источника', function () {
    $analyzer = search_analyzer();
    $store = cache_manager(['array' => ['driver' => 'array']])->store();

    $source = new class implements SynonymSourceContract {
        public int $calls = 0;

        public string $version = 'v1';

        public function groups(): array
        {
            $this->calls++;

            return ['ru' => [['машина', 'автомобиль']]];
        }

        public function version(): string
        {
            return $this->version;
        }
    };

    $make = fn () => (new SynonymRegistry(new SynonymCompiler($analyzer), $analyzer->stemmers(), fn () => $store))->add($source);

    $first = $make();
    $first->map();
    $first->map();
    expect($source->calls)->toBe(1);

    # Другой воркер: в памяти пусто, но карта уже лежит в кэше Neo.
    $make()->map();
    expect($source->calls)->toBe(1);

    $source->version = 'v2';
    $first->map();
    expect($source->calls)->toBe(2);
});
