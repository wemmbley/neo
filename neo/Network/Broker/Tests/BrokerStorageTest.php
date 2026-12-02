<?php

use Neo\Network\Broker\Frame;
use Neo\Network\Broker\Storage\MemoryBrokerStorage;
use Neo\Network\Broker\Storage\SqliteBrokerStorage;

describe('Broker: протокол и хранилища', function () {
    it('кадр всегда одна строка', function () {
        $line = Frame::encode(['payload' => "строка\nс переводом"]);

        expect(substr_count($line, "\n"))->toBe(1);
        expect(Frame::decode(trim($line))['payload'])->toBe("строка\nс переводом");
    });

    $storages = [
        'memory' => fn () => new MemoryBrokerStorage(),
        'sqlite' => fn () => new SqliteBrokerStorage(':memory:'),
    ];

    foreach ($storages as $name => $make) {
        it("хранилище {$name}: порядок, отложенные, ack и повторная выдача", function () use ($make) {
            $s = $make();
            $s->push('a', 'q', 'первое', 100, 100);
            $s->push('b', 'q', 'второе', 100, 100);
            $s->push('c', 'q', 'позже', 500, 100);

            $first = $s->reserve(['q'], 100);
            expect($first['id'])->toBe('a');
            expect($first['attempts'])->toBe(1);

            expect($s->reserve(['q'], 100)['id'])->toBe('b');
            expect($s->reserve(['q'], 100))->toBeNull();            // «c» ещё отложено
            expect($s->reserve(['q'], 500)['id'])->toBe('c');

            expect($s->ack('a'))->toBeTrue();
            expect($s->release('b', 100))->toBeTrue();
            expect($s->reserve(['q'], 100)['attempts'])->toBe(2);    // повторная выдача считается попыткой
            expect($s->stats(100)['q']['reserved'])->toBe(2);
        });
    }
});
