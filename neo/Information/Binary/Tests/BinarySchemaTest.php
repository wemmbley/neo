<?php

declare(strict_types=1);

use Neo\Information\Binary\BinaryDecoder;
use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Datagram;
use Neo\Information\Binary\Exception\BinaryException;

it('Datagram::create() и bool() собирают схему', function () {
    $datagram = Datagram::create(function (Datagram $d) {
        $d->bool('flag');
        $d->uint16('count');
    });

    expect($datagram->encode(['flag' => true, 'count' => 258]))->toBe("\x01\x02\x01");
    expect($datagram->decode("\x00\x01\x00"))->toBe(['flag' => false, 'count' => 1]);
});

it('классовая схема описывается в define()', function () {
    $schema = new class extends BinarySchema {
        public function define(): Datagram
        {
            return Datagram::create(fn (Datagram $d) => $d->uint8('id')->string('name', length: 'uint8'));
        }
    };

    expect($schema->encode(['id' => 7, 'name' => 'ab']))->toBe("\x07\x02ab");
    expect($schema->decode("\x07\x02ab"))->toBe(['id' => 7, 'name' => 'ab']);
});

it('BinarySchema без define() и без полей не создаётся', function () {
    expect(fn () => new BinarySchema())->toThrow(BinaryException::class);
});

it('decodePrefix() читает начало пакета и возвращает прочитанное', function () {
    $header = Datagram::create(fn (Datagram $d) => $d->uint8('type')->uint16('length'))->schema();

    [$data, $consumed] = (new BinaryDecoder())->decodePrefix($header, "\x05\x10\x00rest");

    expect($data)->toBe(['type' => 5, 'length' => 16]);
    expect($consumed)->toBe(3);
});

it('withEndian() меняет только поля без явного порядка байт', function () {
    $schema = Datagram::create(function (Datagram $d) {
        $d->uint16('implicit');
        $d->uint16('explicit', endian: 'little');
    })->schema();

    expect($schema->withEndian('big')->encode(['implicit' => 1, 'explicit' => 1]))->toBe("\x00\x01\x01\x00");

    $fixed = Datagram::create(function (Datagram $d) {
        $d->endian('little');
        $d->uint16('value');
    })->schema();

    expect($fixed->withEndian('big')->encode(['value' => 1]))->toBe("\x01\x00");
});

it('withEndian() доходит до вложенных полей', function () {
    $schema = Datagram::create(function (Datagram $d) {
        $d->uint8('count');
        $d->repeat('items', 'count', fn (Datagram $i) => $i->uint16('v'));
    })->schema();

    expect($schema->withEndian('big')->encode(['count' => 1, 'items' => [['v' => 1]]]))->toBe("\x01\x00\x01");
});
