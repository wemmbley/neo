<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Server;

/**
 * Состояние одного подключённого клиента брокера.
 */
final class ClientConnection
{
    public string $buffer = '';

    /** Не отправленные байты (клиент читает медленнее, чем мы пишем). */
    public string $out = '';

    public bool $authed;

    public bool $closed = false;

    public bool $writing = false;

    /** @var array<string, true> выданные клиенту и не подтверждённые сообщения */
    public array $reserved = [];

    /** @var array<string, true> */
    public array $topics = [];

    /** @param resource $stream */
    public function __construct(
        public readonly int $id,
        public $stream,
        public readonly string $peer,
        bool $authed,
    ) {
        $this->authed = $authed;
    }
}
