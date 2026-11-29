<?php

declare(strict_types=1);

use Neo\Foundation\Runtime\Loop\StreamLoop;

it('вызывает разовый и периодический таймеры и снимает их через cancel()', function () {
    $loop = new StreamLoop();
    $ticks = 0;
    $once = 0;

    $loop->every(0.01, function () use (&$ticks) { $ticks++; });
    $loop->after(0.01, function () use (&$once) { $once++; });
    $cancelled = $loop->after(0.01, function () { throw new RuntimeException('не должен сработать'); });
    $loop->cancel($cancelled);

    $until = microtime(true) + 0.12;

    while (microtime(true) < $until) {
        $loop->tick();
    }

    expect($once)->toBe(1);
    expect($ticks)->toBeGreaterThan(2);
});

it('зовёт обработчик чтения, когда в потоке появились данные, и forget() его отключает', function () {
    $loop = new StreamLoop();
    [$a, $b] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    $got = '';

    $loop->onReadable($b, function ($stream) use (&$got) { $got .= fread($stream, 100); });

    fwrite($a, 'hello');
    $loop->tick();
    expect($got)->toBe('hello');

    $loop->forget($b);
    fwrite($a, 'ignored');
    $loop->tick();
    expect($got)->toBe('hello');

    fclose($a);
    fclose($b);
});

it('останавливается по stop() из обработчика таймера', function () {
    $loop = new StreamLoop();
    $loop->after(0.01, fn () => $loop->stop());

    $loop->run();

    expect($loop->isRunning())->toBeFalse();
});
