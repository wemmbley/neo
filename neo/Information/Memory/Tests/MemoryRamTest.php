<?php

declare(strict_types=1);

use Neo\Foundation\Kernel\DefaultDependencyResolver;
use Neo\Information\Cache\Stores\ArrayStore;
use Neo\Information\Memory\Ram\Ram;
use Neo\Information\Memory\Ram\RamMap;
use Neo\Network\Http\Routing\Route;

final class MemoryRamProbe
{
    public function __construct(public int $a = 1) {}
}

afterEach(function () {
    Ram::reset();
});

test('Ram: выключен — map и store возвращают null', function () {
    Ram::reset();

    expect(Ram::store())->toBeNull();
    expect(Ram::map('x'))->toBeNull();
    expect(Ram::active())->toBeFalse();
});

test('Ram: ошибка при получении стора гасится, рекурсивный запрос не зацикливается', function () {
    Ram::activate(fn () => throw new RuntimeException('boom'));
    expect(Ram::store())->toBeNull();

    Ram::activate(function () {
        expect(Ram::store())->toBeNull();

        return new ArrayStore();
    });
    expect(Ram::store())->toBeInstanceOf(ArrayStore::class);
});

test('RamMap: грузится один раз, пишет пачкой и сливается с чужими записями', function () {
    $store = new ArrayStore();
    $a = new RamMap($store, 'ram.map.t');
    $b = new RamMap($store, 'ram.map.t');

    $a->set('one', 1);
    expect($a->get('one'))->toBe(1);
    expect($store->get('ram.map.t'))->toBe(['one' => 1]);

    $b->set('two', 2);
    $b->flush();
    $a->set('three', 3);
    $a->flush();

    $stored = $store->get('ram.map.t');
    expect($stored['one'])->toBe(1);
    expect($stored['two'])->toBe(2);
});

test('Route: скомпилированный путь берётся из ОЗУ-кэша', function () {
    $store = new ArrayStore();
    Ram::activate(fn () => $store);

    $first = new Route('GET', '/user/{id}/post/{slug?}', fn () => 1);
    $compiled = $first->compile();
    Ram::flush();

    expect($store->get('ram.map.route.compiled'))->toHaveCount(1);

    # Подмена в кэше доказывает, что второй маршрут читает именно его.
    $key = array_key_first($store->get('ram.map.route.compiled'));
    $store->put('ram.map.route.compiled', [$key => ['regex' => '#^marker$#', 'names' => [], 'fields' => [], 'domain' => null]]);
    Ram::reset();
    Ram::activate(fn () => $store);

    $second = new Route('GET', '/user/{id}/post/{slug?}', fn () => 1);
    expect($second->compile()['regex'])->toBe('#^marker$#');
    expect($compiled['regex'])->toContain('(?P<id>');
});

test('Kernel: план сборки класса кэшируется с подписью файла', function () {
    $store = new ArrayStore();
    Ram::activate(fn () => $store);

    $resolver = new DefaultDependencyResolver();
    $method = new ReflectionMethod($resolver, 'inspect');

    $plan = $method->invoke($resolver, MemoryRamProbe::class);
    Ram::flush();

    expect($plan['instantiable'])->toBeTrue();
    $cached = $store->get('ram.map.kernel.plans');
    expect($cached[MemoryRamProbe::class]['plan'])->toBe($plan);
    expect($cached[MemoryRamProbe::class]['stamps'])->toHaveCount(1);
});
