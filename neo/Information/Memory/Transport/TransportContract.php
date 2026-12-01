<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Transport;

/**
 * Транспортный адаптер: как клиент находит демон и как демон принимает соединения.
 * Формат кадров ({@see \Neo\Information\Memory\Protocol\Frame}) от транспорта не зависит.
 */
interface TransportContract
{
    /** unix | tcp | http */
    public function name(): string;

    /** Человекочитаемый адрес для логов и ошибок. */
    public function describe(): string;

    /** Токен доступа; пустая строка — без аутентификации. */
    public function token(): string;

    /**
     * Клиентское соединение (блокирующее).
     *
     * @return resource
     *
     * @throws \Neo\Information\Memory\Exceptions\MemoryConnectionException
     */
    public function connect(float $timeout);

    /**
     * Серверный сокет для демона (неблокирующий режим включает демон).
     *
     * @return resource
     *
     * @throws \Neo\Information\Memory\Exceptions\MemoryException
     */
    public function listen();

    /** Убрать следы после остановки демона (файл сокета). */
    public function cleanup(): void;
}
