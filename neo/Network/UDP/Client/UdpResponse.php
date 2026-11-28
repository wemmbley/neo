<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Client;

use ArrayAccess;
use JsonSerializable;
use LogicException;

/**
 * Разобранный ответ: поля тела читаются как свойства (`$server->hostname`),
 * заголовок лежит в `$server->header`.
 *
 * Если у тела есть поле с именем header или raw, читайте его через get() или `['header']`.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class UdpResponse implements ArrayAccess, JsonSerializable
{
    /**
     * @param array<string, mixed> $header Поля заголовка.
     * @param array<string, mixed> $data   Поля тела.
     */
    public function __construct(
        public readonly array $header,
        private readonly array $data,
        public readonly string $raw,
        public readonly string $protocol,
        public readonly string $packet,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    public function __get(string $name): mixed
    {
        return $this->data[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->data[$name]);
    }

    public function __set(string $name, mixed $value): never
    {
        throw new LogicException('UdpResponse неизменяем.');
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): never
    {
        throw new LogicException('UdpResponse неизменяем.');
    }

    public function offsetUnset(mixed $offset): never
    {
        throw new LogicException('UdpResponse неизменяем.');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->data;
    }
}
