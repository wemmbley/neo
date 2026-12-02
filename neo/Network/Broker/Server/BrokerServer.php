<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Server;

use Closure;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Network\Broker\Frame;
use Neo\Network\Broker\Storage\BrokerStorage;
use RuntimeException;
use Throwable;

/**
 * Сервер брокера сообщений: один процесс, один цикл событий {@see StreamLoop}, протокол {@see Frame}.
 *
 * Что умеет:
 *  - очереди (point-to-point): push → pop → ack/nack. Сообщение получает ровно один потребитель;
 *    выданное, но не подтверждённое возвращается в очередь, если потребитель отключился
 *    или не ответил за visibility_timeout (доставка «минимум один раз»);
 *  - pop с ожиданием (long-poll): пустой запрос паркуется на сервере и просыпается от push;
 *  - отложенные сообщения (delay);
 *  - темы (publish/subscribe): рассылка всем подписчикам, без хранения;
 *  - токен доступа, лимит размера кадра, защита от медленных потребителей;
 *  - встроенные воркеры очереди (см. {@see WorkerSupervisor}).
 *
 * Конфиг: host, port, token, visibility_timeout, max_frame, max_wait.
 */
final class BrokerServer
{
    private const int MAX_ACCEPT_PER_TICK = 64;

    /** Сколько байт можно накопить для медленного клиента, прежде чем отключить его. */
    private const int MAX_OUT = 16_777_216;

    /** @var resource|null */
    private $server = null;

    /** @var array<int, ClientConnection> */
    private array $clients = [];

    /** @var array<int, Waiter> */
    private array $waiters = [];

    private int $waiterSeq = 0;

    /** @var array<string, array<int, ClientConnection>> тема => клиенты */
    private array $topics = [];

    /** @var list<int> */
    private array $timers = [];

    private float $startedAt;

    private int $ticks = 0;

    /** @var array{pushed: int, delivered: int, acked: int, published: int, connections: int} */
    private array $counters = ['pushed' => 0, 'delivered' => 0, 'acked' => 0, 'published' => 0, 'connections' => 0];

    private readonly string $token;

    private readonly int $maxFrame;

    private readonly int $visibility;

    private readonly int $maxWait;

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param array<string, mixed> $config
     * @param Closure(string): void|null $log
     */
    public function __construct(
        private readonly StreamLoop $loop,
        private readonly BrokerStorage $storage,
        private readonly array $config,
        ?Closure $log = null,
        private readonly ?WorkerSupervisor $supervisor = null,
    ) {
        $this->token = (string) ($config['token'] ?? '');
        $this->maxFrame = max(1024, (int) ($config['max_frame'] ?? 8_388_608));
        $this->visibility = max(1, (int) ($config['visibility_timeout'] ?? 300));
        $this->maxWait = max(1, (int) ($config['max_wait'] ?? 30));
        $this->log = $log ?? static function (string $line): void {};
        $this->startedAt = microtime(true);
    }

    public function port(): int
    {
        if ($this->server !== null) {
            $name = (string) stream_socket_get_name($this->server, false);
            $pos = strrpos($name, ':');

            if ($pos !== false) {
                return (int) substr($name, $pos + 1);
            }
        }

        return (int) ($this->config['port'] ?? 9601);
    }

    /** Занимает порт и подписывается на цикл. Сам цикл запускает вызывающий. */
    public function start(): void
    {
        $host = (string) ($this->config['host'] ?? '127.0.0.1');
        $address = 'tcp://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . (int) ($this->config['port'] ?? 9601);

        $server = @stream_socket_server($address, $errno, $error);

        if ($server === false) {
            throw new RuntimeException("Не удалось занять {$address}: {$error} ({$errno}). Порт уже используется?");
        }

        stream_set_blocking($server, false);
        $this->server = $server;
        $this->loop->onReadable($server, fn () => $this->accept());

        # Прежних потребителей больше нет: всё, что числилось выданным, снова доступно.
        $restored = $this->storage->releaseAllReserved();

        if ($restored > 0) {
            ($this->log)("Возвращено в очередь сообщений, выданных до перезапуска: {$restored}");
        }

        $this->timers[] = $this->loop->every(0.5, fn () => $this->tick());
        $this->supervisor?->start();
    }

    public function stop(): void
    {
        foreach ($this->timers as $id) {
            $this->loop->cancel($id);
        }

        $this->timers = [];
        $this->supervisor?->stop();

        foreach ($this->clients as $client) {
            $this->close($client);
        }

        if ($this->server !== null) {
            $this->loop->forget($this->server);
            @fclose($this->server);
            $this->server = null;
        }

        $this->storage->close();
        $this->loop->stop();
    }

    // ------------------------------------------------------------------ Соединения

    private function accept(): void
    {
        for ($i = 0; $i < self::MAX_ACCEPT_PER_TICK; $i++) {
            $stream = @stream_socket_accept($this->server, 0, $peer);

            if ($stream === false) {
                return;
            }

            stream_set_blocking($stream, false);

            $client = new ClientConnection((int) $stream, $stream, (string) $peer, $this->token === '');
            $this->clients[$client->id] = $client;
            $this->counters['connections']++;
            $this->loop->onReadable($stream, fn () => $this->read($client));
        }
    }

    private function read(ClientConnection $client): void
    {
        $data = @fread($client->stream, 65536);

        if ($data === false || ($data === '' && feof($client->stream))) {
            $this->close($client);

            return;
        }

        if ($data === '') {
            return;
        }

        $client->buffer .= $data;

        while (!$client->closed && ($pos = strpos($client->buffer, "\n")) !== false) {
            $line = substr($client->buffer, 0, $pos);
            $client->buffer = substr($client->buffer, $pos + 1);

            if ($line === '') {
                continue;
            }

            if (strlen($line) > $this->maxFrame) {
                $this->reply($client, null, false, 'Кадр больше max_frame.');
                $this->close($client);

                return;
            }

            $this->handleLine($client, $line);
        }

        # Кадр ещё не закончился, а уже не помещается: клиент шлёт мусор или атакует память.
        if (!$client->closed && strlen($client->buffer) > $this->maxFrame) {
            $this->reply($client, null, false, 'Кадр больше max_frame.');
            $this->close($client);
        }
    }

    private function close(ClientConnection $client): void
    {
        if ($client->closed) {
            return;
        }

        $client->closed = true;
        unset($this->clients[$client->id]);

        foreach (array_keys($client->topics) as $topic) {
            unset($this->topics[$topic][$client->id]);

            if (($this->topics[$topic] ?? []) === []) {
                unset($this->topics[$topic]);
            }
        }

        foreach ($this->waiters as $key => $waiter) {
            if ($waiter->client === $client) {
                unset($this->waiters[$key]);
            }
        }

        # Потребитель ушёл, не подтвердив: его сообщения сразу доступны другим.
        if ($client->reserved !== []) {
            $released = $this->storage->releaseMany(array_keys($client->reserved), time());
            ($this->log)("Клиент {$client->peer} отключился, возвращено сообщений: {$released}");
            $this->serveWaiters();
        }

        $this->loop->forget($client->stream);
        @fclose($client->stream);
    }

    // ------------------------------------------------------------------ Команды

    private function handleLine(ClientConnection $client, string $line): void
    {
        $frame = Frame::decode($line);

        if ($frame === null) {
            $this->reply($client, null, false, 'Ожидался JSON-объект.');

            return;
        }

        $id = $frame['id'] ?? null;
        $cmd = (string) ($frame['cmd'] ?? '');

        if (!$client->authed && $cmd !== 'auth') {
            $this->reply($client, $id, false, 'Требуется авторизация (cmd=auth).');
            $this->close($client);

            return;
        }

        try {
            $result = match ($cmd) {
                'auth' => $this->cmdAuth($client, $frame),
                'ping' => ['pong' => true, 'time' => time()],
                'push' => $this->cmdPush($frame),
                'pop' => $this->cmdPop($client, $id, $frame),
                'ack' => $this->cmdAck($client, $frame),
                'nack' => $this->cmdNack($client, $frame),
                'purge' => ['purged' => $this->storage->purge($this->string($frame, 'queue'))],
                'publish' => $this->cmdPublish($frame),
                'subscribe' => $this->cmdSubscribe($client, $frame),
                'unsubscribe' => $this->cmdUnsubscribe($client, $frame),
                'stats' => $this->stats(),
                default => throw new RuntimeException("Неизвестная команда «{$cmd}»."),
            };
        } catch (Throwable $e) {
            if (!$client->closed) {
                $this->reply($client, $id, false, $e->getMessage());
            }

            return;
        }

        # pop без сообщения паркуется: ответ придёт позже (null означает «ответ отправит сервер сам»).
        if ($result !== null && !$client->closed) {
            $this->reply($client, $id, true, $result);
        }
    }

    /** @param array<string, mixed> $frame */
    private function cmdAuth(ClientConnection $client, array $frame): array
    {
        if ($this->token !== '' && !hash_equals($this->token, (string) ($frame['token'] ?? ''))) {
            $this->reply($client, $frame['id'] ?? null, false, 'Неверный токен.');
            $this->close($client);

            throw new RuntimeException('Неверный токен.');
        }

        $client->authed = true;

        return ['authenticated' => true];
    }

    /** @param array<string, mixed> $frame */
    private function cmdPush(array $frame): array
    {
        $queue = $this->name($frame, 'queue');
        $payload = $frame['payload'] ?? null;

        if (!is_string($payload)) {
            throw new RuntimeException('Поле payload должно быть строкой.');
        }

        $delay = max(0, (int) ($frame['delay'] ?? 0));
        $now = time();
        $id = $this->uuid();

        $this->storage->push($id, $queue, $payload, $now + $delay, $now);
        $this->counters['pushed']++;

        if ($delay === 0) {
            $this->serveWaiters();
        }

        return ['id' => $id];
    }

    /**
     * @param array<string, mixed> $frame
     *
     * @return array<string, mixed>|null null: клиент припаркован, ответ будет позже
     */
    private function cmdPop(ClientConnection $client, mixed $requestId, array $frame): ?array
    {
        $queues = $frame['queues'] ?? ($frame['queue'] ?? null);
        $queues = array_values(array_filter((array) $queues, static fn ($q): bool => is_string($q) && $q !== ''));

        if ($queues === []) {
            throw new RuntimeException('Не указаны очереди (queues).');
        }

        $message = $this->storage->reserve($queues, time());

        if ($message !== null) {
            $client->reserved[$message['id']] = true;
            $this->counters['delivered']++;

            return ['message' => $message];
        }

        $wait = min($this->maxWait, max(0, (int) ($frame['wait'] ?? 0)));

        if ($wait === 0) {
            return ['message' => null];
        }

        $this->waiters[++$this->waiterSeq] = new Waiter($client, $requestId, $queues, microtime(true) + $wait);

        return null;
    }

    /** @param array<string, mixed> $frame */
    private function cmdAck(ClientConnection $client, array $frame): array
    {
        $id = $this->string($frame, 'message');
        unset($client->reserved[$id]);

        $acked = $this->storage->ack($id);
        $acked && $this->counters['acked']++;

        return ['acked' => $acked];
    }

    /** @param array<string, mixed> $frame */
    private function cmdNack(ClientConnection $client, array $frame): array
    {
        $id = $this->string($frame, 'message');
        unset($client->reserved[$id]);

        $released = $this->storage->release($id, time() + max(0, (int) ($frame['delay'] ?? 0)));
        $released && $this->serveWaiters();

        return ['released' => $released];
    }

    /** @param array<string, mixed> $frame */
    private function cmdPublish(array $frame): array
    {
        $topic = $this->name($frame, 'topic');
        $payload = $frame['payload'] ?? null;

        if (!is_string($payload)) {
            throw new RuntimeException('Поле payload должно быть строкой.');
        }

        $this->counters['published']++;
        $delivered = 0;

        foreach ($this->topics[$topic] ?? [] as $subscriber) {
            $this->send($subscriber, ['event' => 'message', 'topic' => $topic, 'payload' => $payload, 'time' => time()]);
            $delivered++;
        }

        return ['delivered' => $delivered];
    }

    /** @param array<string, mixed> $frame */
    private function cmdSubscribe(ClientConnection $client, array $frame): array
    {
        foreach ((array) ($frame['topics'] ?? []) as $topic) {
            if (is_string($topic) && $topic !== '') {
                $client->topics[$topic] = true;
                $this->topics[$topic][$client->id] = $client;
            }
        }

        return ['topics' => array_keys($client->topics)];
    }

    /** @param array<string, mixed> $frame */
    private function cmdUnsubscribe(ClientConnection $client, array $frame): array
    {
        foreach ((array) ($frame['topics'] ?? []) as $topic) {
            unset($client->topics[$topic], $this->topics[$topic][$client->id]);

            if (isset($this->topics[$topic]) && $this->topics[$topic] === []) {
                unset($this->topics[$topic]);
            }
        }

        return ['topics' => array_keys($client->topics)];
    }

    /** @return array<string, mixed> */
    public function stats(): array
    {
        return [
            'server' => [
                'uptime' => (int) (microtime(true) - $this->startedAt),
                'clients' => count($this->clients),
                'waiters' => count($this->waiters),
                'storage' => $this->storage->name(),
                'memory' => memory_get_usage(true),
                'workers' => $this->supervisor?->running() ?? 0,
            ] + $this->counters,
            'queues' => $this->storage->stats(time()),
            'topics' => array_map('count', $this->topics),
        ];
    }

    // ------------------------------------------------------------------ Ожидающие pop

    /** Раздаёт появившиеся сообщения «припаркованным» клиентам. */
    private function serveWaiters(): void
    {
        if ($this->waiters === []) {
            return;
        }

        $now = time();
        $empty = [];

        foreach ($this->waiters as $key => $waiter) {
            if ($waiter->client->closed) {
                unset($this->waiters[$key]);

                continue;
            }

            $signature = implode("\0", $waiter->queues);

            # Этот набор очередей уже оказался пустым в текущем проходе: второй раз не спрашиваем.
            if (isset($empty[$signature])) {
                continue;
            }

            $message = $this->storage->reserve($waiter->queues, $now);

            if ($message === null) {
                $empty[$signature] = true;

                continue;
            }

            unset($this->waiters[$key]);
            $waiter->client->reserved[$message['id']] = true;
            $this->counters['delivered']++;
            $this->reply($waiter->client, $waiter->requestId, true, ['message' => $message]);
        }
    }

    private function tick(): void
    {
        $this->ticks++;
        $now = microtime(true);

        foreach ($this->waiters as $key => $waiter) {
            if ($waiter->deadline <= $now) {
                unset($this->waiters[$key]);
                $this->reply($waiter->client, $waiter->requestId, true, ['message' => null]);
            }
        }

        # Сообщения с задержкой становятся доступными со временем, а не по событию.
        $this->serveWaiters();

        if ($this->ticks % 10 === 0) {
            $reclaimed = $this->storage->reclaimExpired(time() - $this->visibility);

            if ($reclaimed > 0) {
                ($this->log)("Потребитель не подтвердил за {$this->visibility} с, возвращено сообщений: {$reclaimed}");
                $this->serveWaiters();
            }
        }

        if ($this->ticks % 4 === 0) {
            $this->supervisor?->tick();
        }
    }

    // ------------------------------------------------------------------ Ввод-вывод

    /** @param array<string, mixed>|list<mixed> $result */
    private function reply(ClientConnection $client, mixed $id, bool $ok, array|string $result): void
    {
        $this->send($client, $ok
            ? ['id' => $id, 'ok' => true, 'result' => $result]
            : ['id' => $id, 'ok' => false, 'error' => $result]);
    }

    /** @param array<string, mixed> $frame */
    private function send(ClientConnection $client, array $frame): void
    {
        if ($client->closed) {
            return;
        }

        $client->out .= Frame::encode($frame);

        if (strlen($client->out) > self::MAX_OUT) {
            ($this->log)("Клиент {$client->peer} не успевает читать, отключаю.");
            $this->close($client);

            return;
        }

        $this->flush($client);
    }

    private function flush(ClientConnection $client): void
    {
        if ($client->closed) {
            return;
        }

        while ($client->out !== '') {
            $written = @fwrite($client->stream, $client->out);

            if ($written === false) {
                $this->close($client);

                return;
            }

            if ($written === 0) {
                break;
            }

            $client->out = substr($client->out, $written);
        }

        if ($client->out !== '' && !$client->writing) {
            $client->writing = true;
            $this->loop->onWritable($client->stream, fn () => $this->flush($client));
        } elseif ($client->out === '' && $client->writing) {
            $client->writing = false;
            $this->loop->offWritable($client->stream);
        }
    }

    // ------------------------------------------------------------------ Помощники

    /** @param array<string, mixed> $frame */
    private function string(array $frame, string $key): string
    {
        $value = $frame[$key] ?? null;

        if (!is_string($value) || $value === '') {
            throw new RuntimeException("Поле {$key} обязательно и должно быть непустой строкой.");
        }

        return $value;
    }

    /** Имя очереди или темы: короткая строка без управляющих символов. @param array<string, mixed> $frame */
    private function name(array $frame, string $key): string
    {
        $value = $this->string($frame, $key);

        if (strlen($value) > 190 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new RuntimeException("Поле {$key}: слишком длинное имя или управляющие символы.");
        }

        return $value;
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
