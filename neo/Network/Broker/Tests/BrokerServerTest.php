<?php

use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Broker\Server\BrokerServer;
use Neo\Network\Broker\Storage\MemoryBrokerStorage;

/**
 * Сквозной тест: настоящий сервер брокера в этом же процессе, «клиент» пишет в сокет напрямую,
 * а цикл событий сервера прокручивается вручную между запросами (блокирующий BrokerClient тут
 * не подходит: сервер и клиент живут в одном потоке).
 */
describe('Broker: сервер по TCP', function () {
    it('push → pop → ack, пустая очередь и неизвестная команда', function () {
        $loop = new StreamLoop();
        $server = new BrokerServer($loop, new MemoryBrokerStorage(), ['host' => '127.0.0.1', 'port' => 0]);
        $server->start();

        $socket = stream_socket_client('tcp://127.0.0.1:' . $server->port(), $errno, $error, 1.0);
        stream_set_blocking($socket, false);

        $send = function (array $frame) use ($socket, $loop): array {
            fwrite($socket, json_encode($frame, JSON_UNESCAPED_UNICODE) . "\n");
            $buffer = '';

            for ($i = 0; $i < 20 && !str_contains($buffer, "\n"); $i++) {
                $loop->tick();
                $buffer .= (string) fread($socket, 65536);
            }

            return (array) json_decode(trim($buffer), true);
        };

        $pushed = $send(['id' => 1, 'cmd' => 'push', 'queue' => 'jobs', 'payload' => 'полезная нагрузка']);
        expect($pushed['ok'])->toBeTrue();

        $popped = $send(['id' => 2, 'cmd' => 'pop', 'queues' => ['jobs']]);
        expect($popped['result']['message']['payload'])->toBe('полезная нагрузка');
        expect($popped['result']['message']['attempts'])->toBe(1);

        $acked = $send(['id' => 3, 'cmd' => 'ack', 'message' => $popped['result']['message']['id']]);
        expect($acked['result']['acked'])->toBeTrue();

        $empty = $send(['id' => 4, 'cmd' => 'pop', 'queues' => ['jobs']]);
        expect($empty['result']['message'])->toBeNull();

        $unknown = $send(['id' => 5, 'cmd' => 'нет-такой']);
        expect($unknown['ok'])->toBeFalse();

        fclose($socket);
        $server->stop();
    });
});
