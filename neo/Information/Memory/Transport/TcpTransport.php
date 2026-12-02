<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Transport;

use Neo\Information\Memory\Exceptions\MemoryConnectionException;
use Neo\Information\Memory\Exceptions\MemoryException;

/**
 * Удалённое подключение и распределённая инфраструктура: демон на другой машине или контейнере,
 * а также единственный вариант в Windows. Вне loopback токен обязателен (проверяет демон при старте).
 * Соединение не постоянное: после connect клиент один раз проходит AUTH, а состояние
 * аутентификации принадлежит соединению.
 */
final class TcpTransport implements TransportContract
{
    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 9510,
        private readonly string $token = '',
        private readonly array $tls = [],
    ) {}

    /**
     * Шифрование канала (tls://). Параметры `tls`: enabled, cert + key (сертификат демона), cafile, verify (проверять
     * сертификат сервера, по умолчанию да), peer_name, passphrase, client_cert + client_key (взаимная проверка).
     * Для открытого канала между машинами это обязательно: токен иначе ходит по сети в открытом виде.
     */
    /** @return array<string, mixed> */
    public function tlsOptions(): array
    {
        return $this->tls;
    }

    public function isTls(): bool
    {
        return filter_var($this->tls['enabled'] ?? false, FILTER_VALIDATE_BOOL);
    }

    public function name(): string
    {
        return 'tcp';
    }

    public function describe(): string
    {
        return ($this->isTls() ? 'tls://' : 'tcp://') . $this->address();
    }

    public function token(): string
    {
        return $this->token;
    }

    public function host(): string
    {
        return $this->host;
    }

    public function port(): int
    {
        return $this->port;
    }

    public function isLoopback(): bool
    {
        return in_array($this->host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }

    public function connect(float $timeout)
    {
        $stream = @stream_socket_client(
            $this->describe(),
            $code,
            $message,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $this->isTls() ? $this->clientContext() : null,
        );

        if ($stream === false) {
            throw new MemoryConnectionException("Memory: демон недоступен ({$this->describe()}): {$message} [{$code}].");
        }

        # socket_import_stream на TLS-потоке ломает шифрованный канал: TCP_NODELAY только для открытого tcp.
        if (!$this->isTls()) {
            self::noDelay($stream);
        }

        return $stream;
    }

    public function listen()
    {
        if ($this->isTls() && (empty($this->tls['cert']) || empty($this->tls['key']))) {
            throw new MemoryException('TLS для демона: укажите transports.tcp.tls.cert и .key (файлы PEM).');
        }

        $server = @stream_socket_server(
            $this->describe(),
            $code,
            $message,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
            $this->isTls() ? $this->serverContext() : null,
        );

        if ($server === false) {
            throw new MemoryException("Не удалось открыть {$this->describe()}: {$message} [{$code}].");
        }

        return $server;
    }

    public function cleanup(): void {}

    /** Отключить алгоритм Нейгла: запросы короткие, задержка важнее. @param resource $stream */
    public static function noDelay($stream): void
    {
        if (function_exists('socket_import_stream') && defined('TCP_NODELAY')) {
            $socket = @socket_import_stream($stream);

            if ($socket !== false && $socket !== null) {
                @socket_set_option($socket, SOL_TCP, TCP_NODELAY, 1);
            }
        }
    }

    /** @return resource */
    private function clientContext()
    {
        $verify = filter_var($this->tls['verify'] ?? true, FILTER_VALIDATE_BOOL);
        $ssl = ['verify_peer' => $verify, 'verify_peer_name' => $verify, 'allow_self_signed' => !$verify];

        foreach (['cafile' => 'cafile', 'peer_name' => 'peer_name', 'client_cert' => 'local_cert', 'client_key' => 'local_pk', 'passphrase' => 'passphrase'] as $from => $to) {
            if (!empty($this->tls[$from])) {
                $ssl[$to] = (string) $this->tls[$from];
            }
        }

        return stream_context_create(['ssl' => $ssl, 'socket' => ['tcp_nodelay' => true]]);
    }

    /** @return resource */
    private function serverContext()
    {
        $ssl = ['local_cert' => (string) $this->tls['cert'], 'local_pk' => (string) $this->tls['key'], 'disable_compression' => true];

        if (!empty($this->tls['passphrase'])) {
            $ssl['passphrase'] = (string) $this->tls['passphrase'];
        }

        # Взаимная проверка: клиент обязан предъявить сертификат, выданный этим CA.
        if (!empty($this->tls['cafile']) && filter_var($this->tls['require_client_cert'] ?? false, FILTER_VALIDATE_BOOL)) {
            $ssl['cafile'] = (string) $this->tls['cafile'];
            $ssl['verify_peer'] = true;
            $ssl['verify_peer_name'] = false;
        }

        return stream_context_create(['ssl' => $ssl, 'socket' => ['tcp_nodelay' => true]]);
    }

    private function address(): string
    {
        return str_contains($this->host, ':') && !str_starts_with($this->host, '[')
            ? '[' . $this->host . ']:' . $this->port
            : $this->host . ':' . $this->port;
    }
}
