<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Server;

use Closure;
use Neo\Foundation\Runtime\Loop\StreamLoop;
use Neo\Information\Memory\Config\MemorySettings;
use Neo\Information\Memory\Engine\ArrayTable;
use Neo\Information\Memory\Engine\SharedTable;
use Neo\Information\Memory\Engine\TableContract;
use Neo\Information\Memory\Exceptions\MemoryException;
use Neo\Information\Memory\MemoryBootstrap;
use Neo\Information\Memory\Protocol\Frame;
use Neo\Information\Memory\Protocol\Op;
use Neo\Information\Memory\Transport\HttpTransport;
use Neo\Information\Memory\Transport\TcpTransport;
use Neo\Information\Memory\Transport\TransportContract;
use Throwable;

/**
 * Демон Memory (`php cli serve:memory`): один PHP-процесс — общее хранилище для всех PHP-процессов.
 *
 * Состав:
 *  - таблица (shm через FFI или массив PHP), см. {@see TableContract};
 *  - основной транспорт (unix/tcp) с бинарным протоколом и, если включён, административный HTTP API;
 *  - раз в snapshot.interval секунд запись изменений в sqlite (состояние + журнал), см. {@see Snapshot};
 *  - таймеры: выметание просроченных ключей и очистка записей старше retention_days.
 *
 * Цикл событий один, поэтому операции над таблицей атомарны без блокировок.
 */
final class MemoryServer
{
    private const int HTTP_REQUEST_LIMIT = 1_048_576;

    private const int HTTP_TIMEOUT = 10;

    private StreamLoop $loop;

    private TableContract $table;

    private CommandHandler $handler;

    private ?Snapshot $snapshot = null;

    private TransportContract $main;

    private ?HttpTransport $http = null;

    /** @var resource|null */
    private $mainServer = null;

    /** @var resource|null */
    private $httpServer = null;

    /**
     * @var array<int, array{stream: resource, kind: string, in: string, out: string, authed: bool, close: bool, since: int}>
     */
    private array $clients = [];

    private int $startedAt = 0;

    private int $connectionsTotal = 0;

    private int $lastSnapshotAt = 0;

    private int $lastSnapshotRows = 0;

    private bool $stopped = false;

    /** @var Closure(string, string): void|null */
    private ?Closure $output;

    /**
     * @param Closure(string $level, string $message): void|null $output вывод в консоль
     */
    public function __construct(
        private readonly MemorySettings $settings,
        ?Closure $output = null,
        private readonly bool $reset = false,
        private readonly ?Closure $clock = null,
    ) {
        $this->output = $output;
        $this->loop = new StreamLoop();
    }

    public function loop(): StreamLoop
    {
        return $this->loop;
    }

    public function table(): TableContract
    {
        return $this->table;
    }

    public function handler(): CommandHandler
    {
        return $this->handler;
    }

    public function snapshot(): ?Snapshot
    {
        return $this->snapshot;
    }

    public function transport(): TransportContract
    {
        return $this->main;
    }

    /**
     * Подготовить всё, но не блокировать: таблица, восстановление, сокеты, таймеры.
     *
     * @throws MemoryException
     */
    public function start(): void
    {
        $this->startedAt = time();
        $this->main = $this->settings->transport();
        $this->guardAuth($this->main);

        if ($this->settings->httpEnabled()) {
            $this->http = $this->settings->http();
            $this->guardAuth($this->http);
        }

        if ($this->settings->snapshotEnabled() || $this->settings->logEnabled()) {
            $this->snapshot = new Snapshot($this->settings->snapshotPath());
        }

        $this->table = $this->openTable();
        $this->handler = new CommandHandler(
            $this->table,
            $this->settings->maxValue(),
            $this->clock,
            fn (): array => $this->extraStats(),
            fn (string $what): string => $what === 'save' ? $this->save() : $this->cleanup(),
            new \Neo\Information\Memory\Engine\Structures((int) $this->settings->get('structures.max_items', 5_000_000), $this->clock),
        );

        $this->log('info', "Memory стартует: движок {$this->table->name()}, транспорт {$this->main->describe()}, pid " . getmypid());
        $this->restore();

        $this->mainServer = $this->main->listen();
        stream_set_blocking($this->mainServer, false);
        $this->loop->onReadable($this->mainServer, fn ($server) => $this->accept($server, 'rpc'));

        if ($this->http !== null) {
            $this->httpServer = $this->http->listen();
            stream_set_blocking($this->httpServer, false);
            $this->loop->onReadable($this->httpServer, fn ($server) => $this->accept($server, 'http'));
            $this->log('info', 'Административный API: ' . $this->http->describe());
        }

        $this->schedule();
        $this->log('info', 'Memory готов принимать соединения.');
        $this->snapshot?->flushLog();
    }

    public function run(): void
    {
        $this->loop->run();
        $this->shutdown();
    }

    /** Остановить цикл: финальный снимок выполнит run() после выхода из цикла. */
    public function stop(): void
    {
        $this->loop->stop();
    }

    // ── Старт ──────────────────────────────────────────────

    private function guardAuth(TransportContract $transport): void
    {
        $remote = ($transport instanceof TcpTransport || $transport instanceof HttpTransport) && !$transport->isLoopback();

        if ($remote && $transport->token() === '') {
            throw new MemoryException("{$transport->describe()}: вне loopback нужен токен (memory.transports.{$transport->name()}.token), иначе хранилище открыто всем.");
        }
    }

    private function openTable(): TableContract
    {
        $engine = $this->settings->engine();

        if (!in_array($engine, ['auto', 'shm', 'array'], true)) {
            throw new MemoryException("memory.engine: допустимо auto, shm или array, получено «{$engine}».");
        }

        if ($engine !== 'array' && MemoryBootstrap::available()) {
            if ($this->reset) {
                MemoryBootstrap::destroy($this->settings->shmKey());
            }

            return SharedTable::open($this->settings->shmKey(), $this->settings->size(), $this->settings->buckets(), $this->clock);
        }

        if ($engine === 'shm') {
            throw new MemoryException('memory.engine=shm, но shm недоступна: ' . (MemoryBootstrap::error() ?? 'неизвестная причина') . '.');
        }

        if ($engine === 'auto') {
            $this->log('warn', 'shm недоступна (' . (MemoryBootstrap::error() ?? '?') . '), использую массив PHP.');
        }

        @ini_set('memory_limit', (string) ($this->settings->size() + 256 * 1024 * 1024));

        return new ArrayTable($this->settings->size(), $this->clock);
    }

    private function restore(): void
    {
        $this->restoreTable();

        # Структуры живут в куче демона (не в shm), поэтому поднимаются из снимка в любом случае.
        if ($this->settings->restore() && $this->snapshot !== null && $this->settings->snapshotEnabled()) {
            $restored = $this->snapshot->restoreStructures($this->handler->structures(), $this->now());

            if ($restored > 0) {
                $this->log('info', "Структуры восстановлены из sqlite: {$restored}.");
            }
        }
    }

    private function restoreTable(): void
    {
        $table = $this->table;

        if ($table instanceof SharedTable) {
            if ($table->wasCorrupted()) {
                $this->log('warn', 'Сегмент shm был прерван посреди записи (прошлый демон упал): он пересоздан.');
            }

            if ($table->recovered() && $table->count() > 0) {
                $this->log('info', 'Данные прошлого запуска найдены в shm: ' . $table->count() . ' ключей, sqlite не нужен.');

                if ($this->settings->snapshotEnabled() && $this->snapshot !== null) {
                    $rows = $this->snapshot->writeAll($table, $this->now());
                    $this->log('info', "Снимок синхронизирован с shm: {$rows} строк.");
                }

                return;
            }
        }

        if ($this->settings->restore() && $this->snapshot !== null && $this->settings->snapshotEnabled()) {
            $restored = $this->snapshot->restoreInto($table, $this->now());
            $this->log('info', $restored > 0 ? "Состояние восстановлено из sqlite: {$restored} ключей." : 'Снимок пуст, стартуем с чистого листа.');
        }
    }

    private function schedule(): void
    {
        $snapshot = $this->settings->snapshotInterval();

        if ($this->settings->snapshotEnabled() && $snapshot > 0) {
            $this->loop->every((float) $snapshot, fn () => $this->save());
        }

        if ($this->settings->sweepInterval() > 0) {
            $this->loop->every((float) $this->settings->sweepInterval(), function (): void {
                $this->table->prune();
                $this->handler->structures()->prune();
            });
        }

        if ($this->settings->cleanupInterval() > 0 && $this->snapshot !== null) {
            $this->loop->every((float) $this->settings->cleanupInterval(), fn () => $this->cleanup());
        }

        $this->loop->every(5.0, fn () => $this->dropIdleHttp());

        if ($this->table instanceof SharedTable) {
            $table = $this->table;
            $table->heartbeat();
            $this->loop->every(1.0, static fn () => $table->heartbeat());
        }

        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->stop());
            pcntl_signal(SIGINT, fn () => $this->stop());
        }
    }

    // ── Снимки и очистка ───────────────────────────────────

    /** Записать изменения в sqlite. Возвращает сообщение для SAVE/HTTP. */
    public function save(): string
    {
        if ($this->snapshot === null || !$this->settings->snapshotEnabled()) {
            $this->snapshot?->flushLog();

            return 'снимки выключены';
        }

        $dirty = $this->handler->takeDirty();
        $rows = $this->snapshot->write($this->table, $dirty['keys'], $dirty['flushed'], $this->now());
        $structRows = $this->snapshot->writeStructures($this->handler->structures(), $dirty['structs'], $this->now());

        if ($structRows === 0 && $this->snapshot->lastError() !== null && ($dirty['structs']['keys'] !== [] || $dirty['structs']['flushed'])) {
            foreach ($dirty['structs']['keys'] as $key) {
                $this->handler->structures()->touch($key);
            }
        }

        $rows += $structRows;

        if ($this->snapshot->lastError() !== null && $rows === 0 && ($dirty['keys'] !== [] || $dirty['flushed'])) {
            # Запись не удалась: вернуть ключи в очередь, чтобы не потерять изменения.
            foreach ($dirty['keys'] as $key) {
                $this->handler->touch($key);
            }

            $this->log('error', 'Снимок не записан: ' . $this->snapshot->lastError());

            return 'ошибка: ' . $this->snapshot->lastError();
        }

        $this->lastSnapshotAt = $this->now();
        $this->lastSnapshotRows = $rows;

        if ($rows > 0 || $dirty['flushed']) {
            $this->log('info', "Снимок: {$rows} изменённых ключей" . ($dirty['flushed'] ? ' (после flush)' : '') . '.');
        }

        return "записано {$rows} строк";
    }

    /** Чистка: просроченное в sqlite, журнал и состояние старше retention_days. */
    public function cleanup(): string
    {
        $pruned = $this->table->prune();

        if ($this->snapshot === null) {
            return "просрочено в арене: {$pruned}";
        }

        $result = $this->snapshot->cleanup($this->settings->retentionDays(), $this->now());
        $dead = [];
        $refreshed = 0;

        foreach ($result['stale'] as $key) {
            if ($this->table->get($key) !== null) {
                $this->handler->touch($key);
                $refreshed++;
            } else {
                $dead[] = $key;
            }
        }

        $this->snapshot->forget($dead);
        $structs = $this->snapshot->cleanupStructures($this->handler->structures(), $this->settings->retentionDays(), $this->now());
        $message = "арена: {$pruned} просроченных; sqlite: {$result['expired']} просроченных, "
            . count($dead) . " старых, {$result['log']} строк журнала; живых обновлено: {$refreshed}; структур удалено: {$structs}";
        $this->log('info', 'Очистка: ' . $message);

        return $message;
    }

    private function shutdown(): void
    {
        if ($this->stopped) {
            return;
        }

        $this->stopped = true;
        $this->log('info', 'Memory останавливается.');

        foreach (array_keys($this->clients) as $id) {
            $this->close($id);
        }

        if ($this->mainServer !== null) {
            $this->loop->forget($this->mainServer);
            fclose($this->mainServer);
        }

        if ($this->httpServer !== null) {
            $this->loop->forget($this->httpServer);
            fclose($this->httpServer);
        }

        $this->save();
        $this->snapshot?->close();
        $this->table->close();
        $this->main->cleanup();
    }

    // ── Соединения ─────────────────────────────────────────

    /** @param resource $server */
    private function accept($server, string $kind): void
    {
        for ($i = 0; $i < 64; $i++) {
            # TLS: рукопожатие делает сам accept, ему нужно время (сокет уже читаем, данные ClientHello на месте).
            $tls = $kind === 'rpc' && $this->main instanceof TcpTransport && $this->main->isTls();
            $stream = @stream_socket_accept($server, $tls ? 1.0 : 0);

            if ($stream === false) {
                return;
            }

            stream_set_blocking($stream, false);

            if ($this->main instanceof TcpTransport && $kind === 'rpc' && !$this->main->isTls()) {
                TcpTransport::noDelay($stream);
            }

            $id = (int) $stream;
            $needsAuth = $kind === 'rpc' && $this->main->token() !== '';
            $this->clients[$id] = [
                'stream' => $stream,
                'kind' => $kind,
                'in' => '',
                'out' => '',
                'authed' => !$needsAuth,
                'close' => false,
                'since' => time(),
            ];
            $this->connectionsTotal++;
            $this->loop->onReadable($stream, fn () => $this->read($id));

            # TLS: по одному соединению за событие (повторный accept с таймаутом ждал бы пустую очередь целую секунду),
            # остальные ожидающие подхватит следующий проход цикла.
            if ($tls) {
                return;
            }
        }
    }

    private function read(int $id): void
    {
        $client = &$this->clients[$id];
        $data = @fread($client['stream'], 262144);

        # TLS: первая запись может быть служебной (пустое чтение), а расшифрованный остаток лежит в буфере OpenSSL,
        # который select не видит. Поэтому вычитываем до двух пустых чтений подряд.
        if ($data !== false && $client['kind'] === 'rpc' && $this->main instanceof TcpTransport && $this->main->isTls()) {
            $empty = $data === '' ? 1 : 0;

            while ($empty < 2 && ($more = @fread($client['stream'], 262144)) !== false) {
                if ($more === '') {
                    $empty++;

                    continue;
                }

                $data .= $more;
                $empty = 0;
            }
        }

        if ($data === false || ($data === '' && feof($client['stream']))) {
            $this->close($id);

            return;
        }

        if ($data === '') {
            return;
        }

        $client['in'] .= $data;

        if ($client['kind'] === 'http') {
            $this->readHttp($id);

            return;
        }

        $this->readRpc($id);
    }

    private function readRpc(int $id): void
    {
        $client = &$this->clients[$id];
        $limit = $this->settings->maxValue() + 65536;
        $offset = 0;
        $length = strlen($client['in']);

        while ($length - $offset >= 4) {
            $size = unpack('N', $client['in'], $offset)[1];

            if ($size > $limit || $size < 1) {
                $client['out'] .= Frame::encode(Frame::ERROR, ['кадр недопустимого размера']);
                $client['close'] = true;
                $offset = $length;

                break;
            }

            if ($length - $offset - 4 < $size) {
                break;
            }

            $body = substr($client['in'], $offset + 4, $size);
            $offset += 4 + $size;
            $client['out'] .= Frame::wrap($this->respond($body, $client));

            if ($client['close']) {
                $offset = $length;

                break;
            }
        }

        $client['in'] = $offset > 0 ? substr($client['in'], $offset) : $client['in'];
        $this->flush($id);
    }

    /**
     * @param array{authed: bool, close: bool} $client
     */
    private function respond(string $body, array &$client): string
    {
        $op = ord($body[0]);

        if ($op === Op::AUTH) {
            $given = Frame::fields($body)[0] ?? '';
            $token = $this->main->token();

            if ($token === '' || hash_equals($token, (string) $given)) {
                $client['authed'] = true;

                return Frame::body(Frame::OK);
            }

            $this->log('warn', 'Неверный токен: соединение закрыто.');
            $client['close'] = true;

            return Frame::body(Frame::ERROR, ['неверный токен']);
        }

        if (!$client['authed']) {
            $client['close'] = true;

            return Frame::body(Frame::ERROR, ['нужна аутентификация (AUTH)']);
        }

        return $this->handler->handle($body);
    }

    private function flush(int $id): void
    {
        $client = &$this->clients[$id];

        if ($client['out'] !== '') {
            $written = @fwrite($client['stream'], $client['out']);

            if ($written === false) {
                $this->close($id);

                return;
            }

            $client['out'] = (string) substr($client['out'], $written);
        }

        if ($client['out'] !== '') {
            $this->loop->onWritable($client['stream'], fn () => $this->flush($id));

            return;
        }

        $this->loop->offWritable($client['stream']);

        if ($client['close']) {
            $this->close($id);
        }
    }

    private function close(int $id): void
    {
        $client = $this->clients[$id] ?? null;

        if ($client === null) {
            return;
        }

        unset($this->clients[$id]);
        $this->loop->forget($client['stream']);
        @fclose($client['stream']);
    }

    private function dropIdleHttp(): void
    {
        $now = time();

        foreach ($this->clients as $id => $client) {
            if ($client['kind'] === 'http' && $now - $client['since'] > self::HTTP_TIMEOUT) {
                $this->close($id);
            }
        }
    }

    // ── HTTP admin ─────────────────────────────────────────

    private function readHttp(int $id): void
    {
        $client = &$this->clients[$id];
        $end = strpos($client['in'], "\r\n\r\n");

        if ($end === false) {
            if (strlen($client['in']) > 16384) {
                $this->httpReply($id, 431, ['error' => 'заголовки слишком большие']);
            }

            return;
        }

        $head = explode("\r\n", substr($client['in'], 0, $end));
        $request = explode(' ', array_shift($head), 3);
        $headers = [];

        foreach ($head as $line) {
            $pos = strpos($line, ':');

            if ($pos !== false) {
                $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }

        $length = (int) ($headers['content-length'] ?? 0);

        if ($length > self::HTTP_REQUEST_LIMIT) {
            $this->httpReply($id, 413, ['error' => 'тело слишком большое']);

            return;
        }

        if (strlen($client['in']) < $end + 4 + $length) {
            return;
        }

        $method = strtoupper($request[0] ?? '');
        $target = $request[1] ?? '/';
        $path = (string) parse_url($target, PHP_URL_PATH);
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);

        [$status, $payload, $type] = $this->route($method, $path, $query, $headers);
        $this->httpReply($id, $status, $payload, $type);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     * @return array{0: int, 1: array<string, mixed>|string, 2: string}
     */
    private function route(string $method, string $path, array $query, array $headers): array
    {
        $json = 'application/json; charset=utf-8';

        if ($path === '/' || $path === '/health') {
            return [200, ['status' => 'ok', 'engine' => $this->table->name(), 'uptime' => time() - $this->startedAt], $json];
        }

        $token = $this->http?->token() ?? '';

        if ($token !== '') {
            $bearer = preg_match('/^Bearer\s+(.+)$/i', $headers['authorization'] ?? '', $m) === 1 ? $m[1] : (string) ($query['token'] ?? '');

            if (!hash_equals($token, $bearer)) {
                return [401, ['error' => 'нужен токен'], $json];
            }
        }

        $key = (string) ($query['key'] ?? '');

        return match (true) {
            $method === 'GET' && $path === '/stats' => [200, $this->stats(), $json],
            $method === 'GET' && $path === '/metrics' => [200, $this->metrics(), 'text/plain; version=0.0.4'],
            $method === 'GET' && $path === '/keys' => [200, ['keys' => $this->table->keys((string) ($query['prefix'] ?? ''), min(1000, max(1, (int) ($query['limit'] ?? 100))))], $json],
            $method === 'GET' && $path === '/entry' => $key === '' ? [400, ['error' => 'нужен параметр key'], $json] : $this->entry($key, $json),
            $method === 'DELETE' && $path === '/entry' => $key === '' ? [400, ['error' => 'нужен параметр key'], $json] : $this->deleteEntry($key, $json),
            $method === 'GET' && $path === '/log' => [200, ['log' => $this->snapshot?->recentLog(min(500, max(1, (int) ($query['limit'] ?? 50)))) ?? []], $json],
            $method === 'POST' && $path === '/flush' => $this->flushAll($json),
            $method === 'POST' && $path === '/prune' => [200, ['pruned' => $this->table->prune()], $json],
            $method === 'POST' && $path === '/save' => [200, ['result' => $this->save()], $json],
            $method === 'POST' && $path === '/cleanup' => [200, ['result' => $this->cleanup()], $json],
            default => [404, ['error' => 'неизвестный маршрут'], $json],
        };
    }

    /** @return array{0: int, 1: array<string, mixed>, 2: string} */
    private function entry(string $key, string $json): array
    {
        $item = $this->table->get($key);

        if ($item === null) {
            return [404, ['error' => 'ключа нет'], $json];
        }

        [$raw, $expires] = $item;
        $type = $raw[0] ?? '';
        $preview = match ($type) {
            's' => substr($raw, 1, 256),
            'i', 'd' => substr($raw, 1),
            'b' => $raw === 'b1' ? 'true' : 'false',
            'n' => 'null',
            default => 'serialized, ' . strlen($raw) . ' байт',
        };

        return [200, [
            'key' => $key,
            'type' => ['s' => 'string', 'i' => 'int', 'd' => 'float', 'b' => 'bool', 'n' => 'null', 'o' => 'serialized'][$type] ?? 'unknown',
            'bytes' => strlen($raw),
            'ttl' => $expires === 0 ? null : max(0, $expires - $this->now()),
            'preview' => $preview,
        ], $json];
    }

    /** @return array{0: int, 1: array<string, mixed>, 2: string} */
    private function deleteEntry(string $key, string $json): array
    {
        $deleted = $this->table->delete($key);

        if ($deleted) {
            $this->handler->touch($key);
        }

        return [$deleted ? 200 : 404, ['deleted' => $deleted], $json];
    }

    /** @return array{0: int, 1: array<string, mixed>, 2: string} */
    private function flushAll(string $json): array
    {
        $count = $this->table->count();
        $this->handler->handle(Frame::body(Op::FLUSH));
        $this->log('warn', "flush через HTTP API: удалено {$count} ключей.");

        return [200, ['flushed' => $count], $json];
    }

    /** @param array<string, mixed>|string $payload */
    private function httpReply(int $id, int $status, array|string $payload, string $type = 'application/json; charset=utf-8'): void
    {
        $client = &$this->clients[$id];
        $body = is_array($payload) ? (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : $payload;
        $reason = [200 => 'OK', 400 => 'Bad Request', 401 => 'Unauthorized', 404 => 'Not Found', 413 => 'Payload Too Large', 431 => 'Request Header Fields Too Large'][$status] ?? 'Error';

        $client['out'] = "HTTP/1.1 {$status} {$reason}\r\nContent-Type: {$type}\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\nCache-Control: no-store\r\n\r\n{$body}";
        $client['in'] = '';
        $client['close'] = true;
        $this->flush($id);
    }

    // ── Статистика ─────────────────────────────────────────

    /** @return array<string, mixed> */
    public function stats(): array
    {
        return ['table' => $this->table->stats(), 'counters' => $this->handler->counters()] + $this->extraStats();
    }

    /** @return array<string, mixed> */
    private function extraStats(): array
    {
        return [
            'server' => [
                'pid' => getmypid(),
                'uptime' => time() - $this->startedAt,
                'transport' => $this->main->describe(),
                'http' => $this->http?->describe(),
                'connections' => count($this->clients),
                'connections_total' => $this->connectionsTotal,
                'php' => PHP_VERSION,
            ],
            'snapshot' => [
                'enabled' => $this->settings->snapshotEnabled(),
                'path' => $this->snapshot?->path(),
                'interval' => $this->settings->snapshotInterval(),
                'last_at' => $this->lastSnapshotAt ?: null,
                'last_rows' => $this->lastSnapshotRows,
                'error' => $this->snapshot?->lastError(),
                'retention_days' => $this->settings->retentionDays(),
            ],
        ];
    }

    private function metrics(): string
    {
        $stats = $this->stats();
        $lines = [];

        foreach ([
            'neo_memory_entries' => $stats['table']['entries'] ?? 0,
            'neo_memory_live_bytes' => $stats['table']['live_bytes'] ?? 0,
            'neo_memory_garbage_bytes' => $stats['table']['garbage_bytes'] ?? 0,
            'neo_memory_capacity_bytes' => $stats['table']['capacity'] ?? 0,
            'neo_memory_connections' => $stats['server']['connections'],
            'neo_memory_uptime_seconds' => $stats['server']['uptime'],
        ] as $name => $value) {
            $lines[] = "# TYPE {$name} gauge";
            $lines[] = "{$name} {$value}";
        }

        foreach ($stats['counters'] as $name => $value) {
            $lines[] = "# TYPE neo_memory_{$name}_total counter";
            $lines[] = "neo_memory_{$name}_total {$value}";
        }

        return implode("\n", $lines) . "\n";
    }

    private function now(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }

    private function log(string $level, string $message): void
    {
        $this->snapshot?->log($level, $message, $this->now());

        if ($this->output !== null) {
            ($this->output)($level, $message);
        }
    }
}
