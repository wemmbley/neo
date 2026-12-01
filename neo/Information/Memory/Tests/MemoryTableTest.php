<?php

declare(strict_types=1);

use Neo\Information\Memory\Engine\ArrayTable;
use Neo\Information\Memory\Engine\SharedTable;
use Neo\Information\Memory\Engine\TableContract;
use Neo\Information\Memory\Exceptions\MemoryFullException;
use Neo\Information\Memory\MemoryBootstrap;

/**
 * Одни и те же проверки для обоих движков.
 *
 * @return array<string, array{0: TableContract, 1: stdClass, 2: Closure}>
 */
function memory_tables(int $size = 4 * 1024 * 1024): array
{
    $tables = [];

    $clock = new stdClass();
    $clock->time = 1_700_000_000;
    $tables['array'] = [new ArrayTable($size, fn () => $clock->time), $clock, static fn () => null];

    if (MemoryBootstrap::available()) {
        $key = 0x5E100000 + random_int(0, 0xFFFFF);
        MemoryBootstrap::destroy($key);
        $shmClock = new stdClass();
        $shmClock->time = 1_700_000_000;
        $tables['shm'] = [
            SharedTable::open($key, $size, 256, fn () => $shmClock->time),
            $shmClock,
            static function () use ($key): void {
                MemoryBootstrap::destroy($key);
            },
        ];
    }

    return $tables;
}

test('Table: set/get/delete/has и перезапись значения другой длины', function () {
    foreach (memory_tables() as $name => [$table, , $cleanup]) {
        $table->set('a', 'один');
        expect($table->get('a'))->toBe(['один', 0]);

        $table->set('a', str_repeat('x', 5000));
        expect(strlen($table->get('a')[0]))->toBe(5000);

        $table->set('a', 'ok');
        expect($table->get('a')[0])->toBe('ok');
        expect($table->count())->toBe(1);

        expect($table->delete('a'))->toBeTrue();
        expect($table->delete('a'))->toBeFalse();
        expect($table->get('a'))->toBeNull();

        $table->set('empty', '');
        expect($table->get('empty')[0])->toBe('');

        $table->close();
        $cleanup();
    }
});

test('Table: срок жизни, add и setExpiry', function () {
    foreach (memory_tables() as $name => [$table, $clock, $cleanup]) {
        $now = $clock->time;
        $table->set('t', 'v', $now + 10);
        expect($table->get('t')[1])->toBe($now + 10);

        $clock->time = $now + 10;
        expect($table->get('t'))->toBeNull();
        expect($table->count())->toBe(0);

        expect($table->add('x', '1'))->toBeTrue();
        expect($table->add('x', '2'))->toBeFalse();
        expect($table->get('x')[0])->toBe('1');

        expect($table->setExpiry('x', $clock->time + 5))->toBeTrue();
        expect($table->setExpiry('nope', 1))->toBeFalse();
        $clock->time += 5;
        expect($table->add('x', '3'))->toBeTrue();

        $table->close();
        $cleanup();
    }
});

test('Table: keys, deletePrefix, prune, flush, entries', function () {
    foreach (memory_tables() as $name => [$table, $clock, $cleanup]) {
        $table->set('p:1', 'a');
        $table->set('p:2', 'b');
        $table->set('q:1', 'c');
        $table->set('old', 'z', $clock->time + 1);

        $keys = $table->keys('p:');
        sort($keys);
        expect($keys)->toBe(['p:1', 'p:2']);
        expect($table->keys('', 2))->toHaveCount(2);

        $clock->time += 2;
        expect($table->prune())->toBe(1);

        $entries = iterator_to_array($table->entries());
        ksort($entries);
        expect(array_keys($entries))->toBe(['p:1', 'p:2', 'q:1']);

        expect($table->deletePrefix('p:'))->toBe(2);
        expect($table->count())->toBe(1);

        $table->flush();
        expect($table->count())->toBe(0);
        expect($table->get('q:1'))->toBeNull();

        $table->set('after', 'flush');
        expect($table->get('after')[0])->toBe('flush');

        $table->close();
        $cleanup();
    }
});

test('Table: переполнение даёт MemoryFullException, дальше таблица живая', function () {
    foreach (memory_tables(1024 * 1024) as $name => [$table, , $cleanup]) {
        $thrown = false;

        try {
            for ($i = 0; $i < 100; $i++) {
                $table->set("big{$i}", str_repeat('z', 100_000));
            }
        } catch (MemoryFullException) {
            $thrown = true;
        }

        expect($thrown)->toBeTrue();

        $table->flush();
        $table->set('ok', '1');
        expect($table->get('ok')[0])->toBe('1');

        $table->close();
        $cleanup();
    }
});

test('Table: случайные операции совпадают с эталоном (в том числе после уплотнения shm)', function () {
    foreach (memory_tables(2 * 1024 * 1024) as $name => [$table, , $cleanup]) {
        mt_srand(42);
        $reference = [];

        for ($i = 0; $i < 6000; $i++) {
            $key = 'k' . mt_rand(0, 300);
            $roll = mt_rand(0, 9);

            if ($roll < 6) {
                $value = str_repeat(chr(65 + $i % 26), mt_rand(0, 800));
                $table->set($key, $value);
                $reference[$key] = $value;
            } elseif ($roll < 8) {
                $table->delete($key);
                unset($reference[$key]);
            } else {
                expect($table->get($key)[0] ?? null)->toBe($reference[$key] ?? null);
            }
        }

        $actual = [];

        foreach ($table->entries() as $key => [$value]) {
            $actual[$key] = $value;
        }

        ksort($actual);
        ksort($reference);
        expect($actual)->toBe($reference);

        $table->close();
        $cleanup();
    }
});

test('SharedTable: повторное подключение видит данные, прерванная запись пересоздаёт сегмент', function () {
    if (!MemoryBootstrap::available()) {
        expect(true)->toBeTrue();

        return;
    }

    $key = 0x5E200000 + random_int(0, 0xFFFFF);
    MemoryBootstrap::destroy($key);

    $first = SharedTable::open($key, 1024 * 1024, 64);
    expect($first->recovered())->toBeFalse();
    $first->set('keep', 'me');
    $first->close();

    $second = SharedTable::open($key, 1024 * 1024, 64);
    expect($second->recovered())->toBeTrue();
    expect($second->get('keep')[0])->toBe('me');
    expect($second->stats()['engine'])->toBe('shm');
    $second->close();

    # Имитация падения посреди записи: dirty = 1 в заголовке (байты 12..15).
    $ffi = MemoryBootstrap::ffi();
    $id = $ffi->shmget($key, 0, 0o600);
    $address = $ffi->shmat($id, null, 0);
    $header = $ffi->cast('NeoMemHeader*', $address);
    $header->dirty = 1;
    $ffi->shmdt($address);

    $third = SharedTable::open($key, 1024 * 1024, 64);
    expect($third->wasCorrupted())->toBeTrue();
    expect($third->recovered())->toBeFalse();
    expect($third->count())->toBe(0);
    $third->close();

    MemoryBootstrap::destroy($key);
});
