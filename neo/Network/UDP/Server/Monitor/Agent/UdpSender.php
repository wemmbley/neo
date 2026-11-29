<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Server\Monitor\Agent;

use Socket;

/**
 * Отправляет пакеты демону мониторинга по UDP: неблокирующе, без ожидания ответа, молча теряя пакеты,
 * если демон не запущен. Адрес должен быть IP (DNS на горячем пути недопустим).
 */
final class UdpSender
{
    private ?Socket $socket = null;

    private bool $failed = false;

    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 9505,
    ) {}

    public function send(string $packet): void
    {
        if ($this->failed) {
            return;
        }

        if ($this->socket === null) {
            $socket = @socket_create(str_contains($this->host, ':') ? AF_INET6 : AF_INET, SOCK_DGRAM, SOL_UDP);

            if ($socket === false) {
                $this->failed = true; # нет расширения sockets или лимит дескрипторов: больше не пробуем

                return;
            }

            @socket_set_nonblock($socket);
            $this->socket = $socket;
        }

        @socket_sendto($this->socket, $packet, strlen($packet), 0, $this->host, $this->port);
    }

    public function close(): void
    {
        if ($this->socket !== null) {
            @socket_close($this->socket);
            $this->socket = null;
        }
    }
}
