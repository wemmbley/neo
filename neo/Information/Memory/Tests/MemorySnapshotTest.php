<?php

declare(strict_types=1);

require_once __DIR__ . '/TestHelpers.php';

use Neo\Information\Memory\Engine\ArrayTable;
use Neo\Information\Memory\Server\CommandHandler;
use Neo\Information\Memory\Server\Snapshot;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;
use Neo\Information\Memory\Codec;

test('Handler: операции, инкремент, лимит значения и «грязные» ключи', function () {
    $table = new ArrayTable();
    $h = new CommandHandler($table, maxValue: 1000);
    $call = static fn (int $op, array $f = []): array => [ord(($b = $h->handle(Frame::body($op, $f)))[0]), Frame::fields($b)];

    expect($call(Op::SET, ['k', Codec::encode(5), 0])[0])->toBe(Frame::OK);
    expect($call(Op::GET, ['k']))->toBe([Frame::OK, [Codec::encode(5)]]);
    expect($call(Op::GET, ['none'])[0])->toBe(Frame::MISS);

    expect($call(Op::INCR, ['n', Codec::encode(2)])[1])->toBe([Codec::encode(2)]);
    expect($call(Op::INCR, ['n', Codec::encode(3)])[1])->toBe([Codec::encode(5)]);
    $call(Op::SET, ['s', Codec::encode('text'), 0]);
    expect($call(Op::INCR, ['s', Codec::encode(1)])[0])->toBe(Frame::MISS);

    expect($call(Op::SET, ['big', Codec::encode(str_repeat('x', 2000)), 0])[0])->toBe(Frame::ERROR);
    expect($call(Op::SET, ['', Codec::encode(1), 0])[0])->toBe(Frame::ERROR);
    expect($call(0x7F)[0])->toBe(Frame::ERROR);

    $dirty = $h->takeDirty();
    sort($dirty['keys']);
    expect($dirty['keys'])->toBe(['k', 'n', 's']);
    expect($h->takeDirty()['keys'])->toBe([]);

    $call(Op::FLUSH);
    expect($h->takeDirty()['flushed'])->toBeTrue();
});

test('Snapshot: изменения пишутся пачкой, удалённые ключи уходят, восстановление пропускает просроченное', function () {
    $dir = memory_tmp_dir();
    $snapshot = new Snapshot($dir . '/s.sqlite');
    $now = 1_700_000_000;
    $table = new ArrayTable(clock: fn () => $now);

    $table->set('live', 'v1');
    $table->set('ttl', 'v2', $now + 100);
    $table->set('gone', 'v3');
    expect($snapshot->write($table, ['live', 'ttl', 'gone'], false, $now))->toBe(3);

    $table->delete('gone');
    $snapshot->write($table, ['gone'], false, $now);
    expect($snapshot->count())->toBe(2);

    $restored = new ArrayTable(clock: fn () => $now + 200);
    expect($snapshot->restoreInto($restored, $now + 200))->toBe(1);
    expect($restored->get('live')[0])->toBe('v1');
    expect($restored->get('ttl'))->toBeNull();

    $snapshot->write($table, [], true, $now);
    expect($snapshot->count())->toBe(0);
    $snapshot->close();
});

test('Snapshot: журнал пишется и чистится по сроку, старое состояние ищется по retention', function () {
    $dir = memory_tmp_dir();
    $snapshot = new Snapshot($dir . '/s.sqlite');
    $now = 1_700_000_000;
    $day = 86400;

    $table = new ArrayTable(clock: fn () => $now);
    $table->set('old', 'a');
    $table->set('fresh', 'b');
    $table->set('expired', 'c', $now - 1);
    $snapshot->write($table, ['old'], false, $now - 8 * $day);
    $snapshot->write($table, ['fresh'], false, $now - 1 * $day);

    $snapshot->log('info', 'давно', $now - 8 * $day);
    $snapshot->log('info', 'недавно', $now - 60);
    $snapshot->flushLog();
    expect($snapshot->recentLog())->toHaveCount(2);

    $result = $snapshot->cleanup(7, $now);
    expect($result['log'])->toBe(1);
    expect($result['stale'])->toBe(['old']);
    expect(array_column($snapshot->recentLog(), 'message'))->toBe(['недавно']);

    expect($snapshot->dropStale(7, $now))->toBe(1);
    expect($snapshot->count())->toBe(1);
    $snapshot->close();
});

test('Snapshot: недоступный путь не роняет демон', function () {
    $snapshot = new Snapshot('/proc/definitely/not/writable/s.sqlite');

    expect($snapshot->available())->toBeFalse();
    expect($snapshot->write(new ArrayTable(), ['x'], false))->toBe(0);
    expect($snapshot->lastError())->not->toBeNull();
});
