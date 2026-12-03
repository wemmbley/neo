<?php

declare(strict_types=1);

namespace Modules\Payment\Server;

/** Ответ песочницы до отправки в сокет: чтобы маршруты можно было тестировать без сети. */
final readonly class SandboxResponse
{
    /** @param array<string, string> $headers */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    /** @param array<string, mixed> $data */
    public static function json(int $status, array $data): self
    {
        return new self($status, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ], json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    public static function html(int $status, string $html): self
    {
        return new self($status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
        ], $html);
    }

    public static function redirect(string $location): self
    {
        return new self(303, ['Location' => $location, 'Cache-Control' => 'no-store'], '');
    }
}
