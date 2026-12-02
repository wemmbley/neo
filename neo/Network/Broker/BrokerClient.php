<?php

declare(strict_types=1);

namespace Neo\Network\Broker;

use Neo\Network\Broker\Exceptions\BrokerConnectionException;
use Neo\Network\Broker\Exceptions\BrokerException;

/**
 * Клиент брокера: блокирующее соединение TCP, запрос и ответ строго по очереди.
 *
 *   $client->push('mail', $payload);                 // положить сообщение в очередь
 *   $message = $client->pop(['mail'], wait: 5);      // взять сообщение (ждать до 5 с на стороне брокера)
 *   $client->ack($message['id']);                    // подтвердить обработку
 *   $client->publish('news', '{"a":1}');             // разослать всем подписчикам темы
 *   $client->subscribe(['news'], fn (array $e) => ...);
 *
 * Если брокер перезапустился, клиент переподключается сам. Команды, которые безопасно повторить
 * (pop, ack, nack, stats...), повторяются один раз; push и publish после успешной отправки
 * не повторяются: иначе сообщение могло бы продублироваться.
 *
 * Один клиент нельзя делить между корутинами Swoole: для каждой операции берите новый
 * через BrokerManager::client().
 */
final class BrokerClient
{
    private const array REPEATABLE = ['ping', 'pop', 'ack', 'nack', 'stats', 'purge', 'subscribe', 'unsubscribe', 'auth'];

    private const int MAX_BUFFER = 67_108_864;

    /** @var resource|null */
    private $stream = null;

    private string $buffer = '';

    private int $seq = 0;

    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 9601,
        private readonly string $token = '',
        private readonly float $connectTimeout = 2.0,
        private readonly float $timeout = 5.0,
        private readonly bool $persistent = false,
    ) {}

    public function isPersistent(): bool
    {
        return $this->persistent;
    }

    // ------------------------------------------------------------------ Очереди

    /** @return string идентификатор сообщения */
    public function push(string $queue, string $payload, int $delay = 0): string
    {
        $result = $this->request('push', ['queue' => $queue, 'payload' => $payload, 'delay' => max(0, $delay)]);

        return (string) ($result['id'] ?? '');
    }

    /**
     * @param list<string> $queues Очереди по убыванию приоритета.
     * @param int          $wait   Сколько секунд брокер может держать запрос, если сообщений нет.
     *
     * @return array{id: string, queue: string, payload: string, attempts: int}|null
     */
    public function pop(array $queues, int $wait = 0): ?array
    {
        $result = $this->request('pop', ['queues' => array_values($queues), 'wait' => max(0, $wait)], $wait + $this->timeout);
        $message = $result['message'] ?? null;

        return is_array($message) ? $message : null;
    }

    public function ack(string $id): bool
    {
        return (bool) ($this->request('ack', ['message' => $id])['acked'] ?? false);
    }

    /** Вернуть сообщение в очередь (повтор через $delay секунд). */
    public function nack(string $id, int $delay = 0): bool
    {
        return (bool) ($this->request('nack', ['message' => $id, 'delay' => max(0, $delay)])['released'] ?? false);
    }

    public function purge(string $queue): int
    {
        return (int) ($this->request('purge', ['queue' => $queue])['purged'] ?? 0);
    }

    // ------------------------------------------------------------------ Темы (рассылка)

    /** @return int сколько подписчиков получили сообщение */
    public function publish(string $topic, string $payload): int
    {
        return (int) ($this->request('publish', ['topic' => $topic, 'payload' => $payload])['delivered'] ?? 0);
    }

    /**
     * Подписывает соединение на темы и блокируется, передавая события в $onEvent.
     * Возврат false из обработчика завершает подписку. После subscribe() соединение
     * работает только на приём событий: для остальных команд откройте другое.
     *
     * @param list<string>                      $topics
     * @param callable(array<string, mixed>): mixed $onEvent
     * @param float|null                        $idleTimeout Через сколько секунд тишины вернуть управление (null = ждать вечно).
     */
    public function subscribe(array $topics, callable $onEvent, ?float $idleTimeout = null): void
    {
        $this->request('subscribe', ['topics' => array_values($topics)]);

        while (true) {
            $frame = $this->readFrame($idleTimeout ?? 3600.0, true);

            if ($frame === null) {
                return;
            }

            if (($frame['event'] ?? null) !== null && $onEvent($frame) === false) {
                return;
            }
        }
    }

    // ------------------------------------------------------------------ Служебное

    /** @return array<string, mixed> */
    public function stats(): array
    {
        return $this->request('stats');
    }

    public function ping(): bool
    {
        try {
            return (bool) ($this->request('ping')['pong'] ?? false);
        } catch (BrokerException) {
            return false;
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }

        $this->stream = null;
        $this->buffer = '';
    }

    /**
     * Отправляет команду и ждёт ответ.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed> поле result ответа
     */
    public function request(string $cmd, array $params = [], ?float $timeout = null): array
    {
        $attempts = in_array($cmd, self::REPEATABLE, true) ? 2 : 1;

        for ($attempt = 1; ; $attempt++) {
            $sent = false;

            try {
                $this->connect();
                $id = ++$this->seq;
                $this->write(Frame::encode(['id' => $id, 'cmd' => $cmd] + $params));
                $sent = true;

                return $this->awaitResponse($id, $timeout ?? $this->timeout);
            } catch (BrokerConnectionException $e) {
                $this->close();

                # Не удалось даже отправить: повтор безопасен для любой команды.
                if (($sent === false && $attempt < 2) || ($attempt < $attempts)) {
                    continue;
                }

                throw $e;
            }
        }
    }

    // ------------------------------------------------------------------ Внутренняя кухня

    private function connect(): void
    {
        if (is_resource($this->stream)) {
            return;
        }

        $host = str_contains($this->host, ':') ? '[' . $this->host . ']' : $this->host;
        $stream = @stream_socket_client("tcp://{$host}:{$this->port}", $errno, $error, $this->connectTimeout);

        if ($stream === false) {
            throw new BrokerConnectionException("Брокер {$this->host}:{$this->port} недоступен: {$error} ({$errno}). Запущен ли `php cli serve:broker`?");
        }

        stream_set_blocking($stream, true);
        $this->stream = $stream;
        $this->buffer = '';

        if ($this->token !== '') {
            $id = ++$this->seq;
            $this->write(Frame::encode(['id' => $id, 'cmd' => 'auth', 'token' => $this->token]));
            $this->awaitResponse($id, $this->timeout);
        }
    }

    private function write(string $data): void
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $n = @fwrite($this->stream, substr($data, $written));

            if ($n === false || $n === 0) {
                throw new BrokerConnectionException('Связь с брокером потеряна при отправке.');
            }

            $written += $n;
        }
    }

    /** @return array<string, mixed> */
    private function awaitResponse(int $id, float $timeout): array
    {
        while (true) {
            $frame = $this->readFrame($timeout, false);

            if ($frame === null || ($frame['id'] ?? null) !== $id) {
                # События подписки и ответы на давно закрытые запросы пропускаем.
                continue;
            }

            if (($frame['ok'] ?? false) !== true) {
                throw new BrokerException('Брокер отклонил команду: ' . (string) ($frame['error'] ?? 'неизвестная ошибка'));
            }

            return is_array($frame['result'] ?? null) ? $frame['result'] : [];
        }
    }

    /**
     * Читает один кадр. При $nullOnTimeout возвращает null по таймауту, иначе бросает исключение.
     *
     * @return array<string, mixed>|null
     */
    private function readFrame(float $timeout, bool $nullOnTimeout): ?array
    {
        $deadline = microtime(true) + $timeout;

        while (true) {
            $pos = strpos($this->buffer, "\n");

            if ($pos !== false) {
                $line = substr($this->buffer, 0, $pos);
                $this->buffer = substr($this->buffer, $pos + 1);
                $frame = Frame::decode($line);

                if ($frame === null) {
                    continue;
                }

                return $frame;
            }

            if (strlen($this->buffer) > self::MAX_BUFFER) {
                throw new BrokerConnectionException('Ответ брокера слишком большой.');
            }

            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                if ($nullOnTimeout) {
                    return null;
                }

                throw new BrokerConnectionException('Брокер не ответил вовремя.');
            }

            $read = [$this->stream];
            $write = $except = null;
            $seconds = (int) $remaining;
            $micro = (int) (($remaining - $seconds) * 1_000_000);

            # false: прервано сигналом (Ctrl+C у воркера); просто идём на новый круг.
            if (@stream_select($read, $write, $except, $seconds, $micro) === false) {
                continue;
            }

            if ($read === []) {
                continue;
            }

            $chunk = @fread($this->stream, 65536);

            if ($chunk === false || ($chunk === '' && feof($this->stream))) {
                throw new BrokerConnectionException('Брокер закрыл соединение.');
            }

            $this->buffer .= $chunk;
        }
    }
}
