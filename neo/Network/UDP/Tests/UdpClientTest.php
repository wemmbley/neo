<?php

declare(strict_types=1);

use Neo\Foundation\Config\Config;
use Neo\Foundation\Kernel\Kernel;
use Neo\Foundation\Kernel\ServiceContainer;
use Neo\Information\Binary\Datagram;
use Neo\Network\UDP\Address;
use Neo\Network\UDP\Client\StreamTransport;
use Neo\Network\UDP\Client\UdpClient;
use Neo\Network\UDP\Client\UdpResponse;
use Neo\Network\UDP\Exceptions\UdpException;
use Neo\Network\UDP\Exceptions\UdpProtocolException;
use Neo\Network\UDP\Exceptions\UdpTimeoutException;
use Neo\Network\UDP\Facades\Udp;
use Neo\Network\UDP\Protocol\Packet;
use Neo\Network\UDP\Protocol\Protocol;
use Neo\Network\UDP\Tests\Support\FakeTransport;
use Neo\Network\UDP\Tests\Support\SampHeader;
use Neo\Network\UDP\Tests\Support\SampProtocol;
use Neo\Network\UDP\Tests\Support\SampServer;
use Neo\Network\UDP\UdpServiceProvider;

beforeEach(function () {
    Protocol::flush();

    $this->previousKernel = Kernel::peekInstance();
});

afterEach(function () {
    Protocol::flush();

    Kernel::setInstance($this->previousKernel);
});

// Класс-вариант: SampProtocol extends Protocol.

it('собирает запрос и разбирает ответ классового протокола', function () {
    $transport = new FakeTransport([SampServer::infoResponse('127.0.0.1', 7777)]);
    $client = new UdpClient($transport);

    $server = $client->request('127.0.0.1:7777', [SampProtocol::class, 'info']);

    expect($transport->sent)->toHaveCount(1);
    expect($transport->sent[0]['payload'])->toBe(SampServer::header('127.0.0.1', 7777, 0x69));
    expect($transport->sent[0]['to'])->toBe('127.0.0.1:7777');
    expect($server)->toBeInstanceOf(UdpResponse::class);
    expect($server->hostname)->toBe('Neo RP');
    expect($server->players)->toBe(12);
    expect($server->max_players)->toBe(100);
    expect($server->language)->toBe('ru');
    expect($server->header['opcode'])->toBe(0x69);
    expect($server->header['port'])->toBe(7777);
    expect($server->toArray()['gamemode'])->toBe('Neo!');
});

// Фасадный вариант: Protocol::define() + строка «protocol::packet».

it('работает с протоколом из реестра по имени', function () {
    $header = Datagram::create(function ($datagram) {
        $datagram->constant('signature', 'SAMP');
        $datagram->bytes('ip', 4);
        $datagram->uint16('port');
        $datagram->uint8('opcode');
    });

    $response = Datagram::create(function ($datagram) {
        $datagram->bool('password');
        $datagram->uint16('players');
        $datagram->uint16('max_players');
        $datagram->string('hostname', length: 'uint32');
        $datagram->string('gamemode', length: 'uint32');
        $datagram->string('language', length: 'uint32');
    });

    $packet = Packet::define('info')->key(0x69)->request(null)->response($response);

    Protocol::define('samp')
        ->transport('udp')
        ->endian('little')
        ->header($header)
        ->discriminate('opcode')
        ->packet($packet);

    $transport = new FakeTransport([SampServer::infoResponse('10.0.0.5', 7777)]);

    $server = (new UdpClient($transport))->request('10.0.0.5:7777', 'samp::info', [], 3000, 1);

    expect($transport->sent[0]['payload'])->toBe(SampServer::header('10.0.0.5', 7777, 0x69));
    expect($transport->sent[0]['timeout'])->toBe(3000);
    expect($server->hostname)->toBe('Neo RP');
    expect($server->password)->toBeTrue();
});

it('Protocol::request() и SampProtocol::request() идут через контейнер', function () {
    $transport = new FakeTransport([
        SampServer::infoResponse('127.0.0.1', 7777, 'Via Protocol'),
        SampServer::infoResponse('127.0.0.1', 7777, 'Via Facade'),
    ]);

    $container = new ServiceContainer();
    $kernel = new Kernel($container, sys_get_temp_dir(), [UdpServiceProvider::class]);
    $container->instance(Config::class, new Config(['udp' => ['timeout' => 500, 'retries' => 0]]));
    $container->instance(UdpClient::class, new UdpClient($transport, 500, 0));

    expect(SampProtocol::request('127.0.0.1:7777', 'info')->hostname)->toBe('Via Protocol');
    expect(Udp::request('127.0.0.1:7777', [SampProtocol::class, 'info'])->hostname)->toBe('Via Facade');
    expect($transport->sent)->toHaveCount(2);
    expect($kernel)->toBeInstanceOf(Kernel::class);
});

// Порядок байт.

it('порядок байт протокола применяется к схемам без явного endian', function () {
    $header = Datagram::create(function ($d) {
        $d->constant('signature', 'SAMP');
        $d->bytes('ip', 4);
        $d->uint16('port');
        $d->uint8('opcode');
    });

    Protocol::define('big')->endian('big')->header($header)->discriminate('opcode')
        ->packet(Packet::define('ping')->key(1));

    $transport = new FakeTransport();

    (new UdpClient($transport))->request('127.0.0.1:7777', 'big::ping');

    expect($transport->sent[0]['payload'])->toBe('SAMP' . inet_pton('127.0.0.1') . pack('n', 7777) . chr(1));
    expect($transport->sent[0]['expect'])->toBeFalse();
});

// Повторы и таймауты.

it('повторяет запрос после таймаута', function () {
    $transport = new FakeTransport([
        new UdpTimeoutException('нет ответа'),
        SampServer::infoResponse('127.0.0.1', 7777),
    ]);

    $server = (new UdpClient($transport))->request('127.0.0.1:7777', [SampProtocol::class, 'info'], retries: 1);

    expect($transport->sent)->toHaveCount(2);
    expect($server->hostname)->toBe('Neo RP');
});

it('бросает UdpTimeoutException, когда попытки закончились', function () {
    $transport = new FakeTransport([new UdpTimeoutException('1'), new UdpTimeoutException('2'), new UdpTimeoutException('3')]);

    expect(fn () => (new UdpClient($transport))->request('127.0.0.1:7777', [SampProtocol::class, 'info'], retries: 2))
        ->toThrow(UdpTimeoutException::class);

    expect($transport->sent)->toHaveCount(3);
});

// Ошибки.

it('отвергает ответ с чужим ключом пакета', function () {
    $transport = new FakeTransport([SampServer::infoResponse('127.0.0.1', 7777, opcode: 0x70)]);

    expect(fn () => (new UdpClient($transport))->request('127.0.0.1:7777', [SampProtocol::class, 'info']))
        ->toThrow(UdpProtocolException::class);
});

it('отвергает ответ, который не соответствует схеме', function () {
    $transport = new FakeTransport([SampServer::header('127.0.0.1', 7777, 0x69) . 'xx']);

    expect(fn () => (new UdpClient($transport))->request('127.0.0.1:7777', [SampProtocol::class, 'info']))
        ->toThrow(UdpProtocolException::class);
});

it('сообщает о неизвестном протоколе и пакете', function () {
    $client = new UdpClient(new FakeTransport());

    expect(fn () => $client->request('127.0.0.1:7777', 'nope::info'))->toThrow(UdpException::class);
    expect(fn () => $client->request('127.0.0.1:7777', [SampProtocol::class, 'nope']))->toThrow(UdpException::class);
    expect(fn () => $client->request('127.0.0.1:7777', 'badschema'))->toThrow(UdpException::class);
});

it('разбирает адреса', function () {
    expect(Address::parse('185.169.134.239:7777')->port)->toBe(7777);
    expect(Address::parse('[::1]:3478')->host)->toBe('::1');
    expect((string) Address::parse('[::1]:3478'))->toBe('[::1]:3478');
    expect(fn () => Address::parse('no-port'))->toThrow(UdpException::class);
    expect(fn () => Address::parse('host:70000'))->toThrow(UdpException::class);
});

// Настоящий сокет: дочерний PHP-процесс отвечает на одну датаграмму.

it('обменивается датаграммой по реальному UDP-сокету', function () {
    if (!function_exists('proc_open')) {
        expect(true)->toBeTrue();

        return;
    }

    $probe = stream_socket_server('udp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND);
    $port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);

    $reply = SampServer::infoResponse('127.0.0.1', $port, 'Real Socket');

    $script = '$s = stream_socket_server("udp://127.0.0.1:' . $port . '", $e, $m, STREAM_SERVER_BIND);'
        . 'echo "ready\n"; $p = ""; stream_set_timeout($s, 5);'
        . '$d = stream_socket_recvfrom($s, 65535, 0, $p);'
        . 'stream_socket_sendto($s, base64_decode("' . base64_encode($reply) . '"), 0, $p);';

    $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fgets($pipes[1]);

    try {
        $server = (new UdpClient(new StreamTransport()))->request("127.0.0.1:{$port}", [SampProtocol::class, 'info'], timeout: 3000, retries: 0);

        expect($server->hostname)->toBe('Real Socket');
    } finally {
        proc_terminate($process);
        proc_close($process);
    }
});

it('StreamTransport сообщает о таймауте, если ответа нет', function () {
    $probe = stream_socket_server('udp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND);
    $port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);

    try {
        expect(fn () => (new StreamTransport())->exchange(new Address('127.0.0.1', $port), 'ping', 150))
            ->toThrow(UdpTimeoutException::class);
    } finally {
        fclose($probe);
    }
});

it('SampHeader доступен как класс-схема', function () {
    $header = new SampHeader();

    expect($header->fields[0]['kind'])->toBe('constant');
    expect($header->endian)->toBe('little');
});
