<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/** Ответ гейта. Куки отдельно от заголовков: у Swoole, сокетов и SAPI они отправляются по-разному. */
final class GateResponse
{
    /**
     * @param array<string, string> $headers
     * @param list<array{name: string, value: string, expires: int, secure: bool}> $cookies
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $cookies = [],
    ) {}

    /** Строки для заголовков Set-Cookie. @return list<string> */
    public function cookieHeaders(): array
    {
        $lines = [];

        foreach ($this->cookies as $c) {
            $lines[] = $c['name'] . '=' . rawurlencode($c['value'])
                . '; Expires=' . gmdate('D, d M Y H:i:s', $c['expires']) . ' GMT'
                . '; Max-Age=' . max(0, $c['expires'] - time())
                . '; Path=/; HttpOnly; SameSite=Lax' . ($c['secure'] ? '; Secure' : '');
        }

        return $lines;
    }

    /** Заголовки одним массивом name => string|list<string> (для сокетного сервера). @return array<string, string|list<string>> */
    public function allHeaders(): array
    {
        $headers = $this->headers;
        $cookies = $this->cookieHeaders();

        if ($cookies !== []) {
            $headers['Set-Cookie'] = $cookies;
        }

        return $headers;
    }
}
