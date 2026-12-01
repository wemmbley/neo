<?php

declare(strict_types=1);

use Neo\Information\Memory\Codec;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\Protocol\Frame;

test('Codec: значения всех типов возвращаются как были', function () {
    foreach ([
        'строка', '', 0, -7, PHP_INT_MAX, 1.5, -0.25, true, false, null,
        ['a' => [1, 2], 'b' => null], new ArrayObject([1, 2, 3]),
    ] as $value) {
        $back = Codec::decode(Codec::encode($value));

        if (is_object($value)) {
            expect($back)->toEqual($value);
        } else {
            expect($back)->toBe($value);
        }
    }
});

test('Codec: float сохраняется без потери точности, INF/NAN уходят в serialize', function () {
    expect(Codec::decode(Codec::encode(0.1 + 0.2)))->toBe(0.1 + 0.2);
    expect(Codec::decode(Codec::encode(INF)))->toBe(INF);
    expect(is_nan(Codec::decode(Codec::encode(NAN))))->toBeTrue();
});

test('Codec: add складывает только числа и сохраняет тип', function () {
    expect(Codec::decode(Codec::add(Codec::encode(2), Codec::encode(3))))->toBe(5);
    expect(Codec::decode(Codec::add(Codec::encode(2), Codec::encode(0.5))))->toBe(2.5);
    expect(Codec::add(Codec::encode('x'), Codec::encode(1)))->toBeNull();
    expect(is_float(Codec::decode(Codec::add(Codec::encode(PHP_INT_MAX), Codec::encode(1)))))->toBeTrue();
});

test('Codec: пустое и неизвестное значение — MemoryException', function () {
    expect(fn () => Codec::decode(''))->toThrow(MemoryException::class);
    expect(fn () => Codec::decode('?x'))->toThrow(MemoryException::class);
    expect(fn () => Codec::decode('oне-serialize'))->toThrow(MemoryException::class);
});

test('Codec: то, что нельзя сериализовать, даёт MemoryException', function () {
    expect(fn () => Codec::encode(fn () => 1))->toThrow(MemoryException::class);
});

test('Frame: поля с nil и бинарными данными проходят туда и обратно', function () {
    $body = Frame::body(Frame::OK, ['a', null, '', "\0\xFF\n", 12]);

    expect(Frame::fields($body))->toBe(['a', null, '', "\0\xFF\n", '12']);
});

test('Frame: оборванный или лживый кадр — MemoryException', function () {
    expect(fn () => Frame::fields("\x00\x00\x00"))->toThrow(MemoryException::class);
    expect(fn () => Frame::fields("\x00\x00\x00\x00\x09ab"))->toThrow(MemoryException::class);
});
