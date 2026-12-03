<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/** Запрос в минимальном виде: то, что нужно гейту. Собирается адаптерами из Swoole, сокетов и SAPI. */
final class GateRequest
{
    /**
     * @param array<string, string> $headers имена в нижнем регистре
     * @param array<string, string> $cookies
     * @param array<string, string> $post
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $query,
        public readonly string $peer,
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly array $post = [],
        public readonly bool $tls = false,
    ) {}

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    public function uri(): string
    {
        return $this->path . ($this->query !== '' ? '?' . $this->query : '');
    }
}
