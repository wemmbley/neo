<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Protocol;

use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Datagram;
use Neo\Network\UDP\Exceptions\UdpException;

/**
 * Один пакет протокола: имя, ключ (значение поля-дискриминатора в заголовке),
 * схема запроса и схема ответа. Запрос и ответ необязательны:
 * без запроса тело пустое, без ответа клиент только отправляет датаграмму.
 *
 *   Packet::define('info')->key(0x69)->request($request)->response($response);
 */
final class Packet
{
    private int|string|null $key = null;

    private int|string|null $responseKey = null;

    private ?BinarySchema $request = null;

    private ?BinarySchema $response = null;

    private function __construct(public readonly string $name) {}

    public static function define(string $name): self
    {
        return new self($name);
    }

    public function key(int|string|null $key): self
    {
        $this->key = $key;

        return $this;
    }

    /** Ключ в ответе, если он отличается от ключа запроса. */
    public function responseKey(int|string|null $key): self
    {
        $this->responseKey = $key;

        return $this;
    }

    /** @param BinarySchema|Datagram|class-string<BinarySchema>|string|null $schema */
    public function request(BinarySchema|Datagram|string|null $schema): self
    {
        $this->request = self::schema($schema);

        return $this;
    }

    /** @param BinarySchema|Datagram|class-string<BinarySchema>|string|null $schema */
    public function response(BinarySchema|Datagram|string|null $schema): self
    {
        $this->response = self::schema($schema);

        return $this;
    }

    public function keyValue(): int|string|null
    {
        return $this->key;
    }

    public function responseKeyValue(): int|string|null
    {
        return $this->responseKey ?? $this->key;
    }

    public function requestSchema(): ?BinarySchema
    {
        return $this->request;
    }

    public function responseSchema(): ?BinarySchema
    {
        return $this->response;
    }

    /**
     * Приводит схему к BinarySchema. Строка: имя класса-наследника BinarySchema
     * или имя датаграммы, зарегистрированной в Datagram::register().
     */
    public static function schema(BinarySchema|Datagram|string|null $schema): ?BinarySchema
    {
        if ($schema === null || $schema instanceof BinarySchema) {
            return $schema;
        }

        if ($schema instanceof Datagram) {
            return $schema->schema();
        }

        if (is_subclass_of($schema, BinarySchema::class)) {
            return new $schema();
        }

        return Datagram::registered($schema)
            ?? throw new UdpException("Схема «{$schema}» не найдена: это не класс BinarySchema и не зарегистрированная датаграмма.");
    }
}
