<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

/**
 * Разобранный HTTP/1.x запрос из сокета: ещё не Neo\Network\Http\Request, а «сырые» части.
 * Имена заголовков в нижнем регистре; повторяющиеся склеены через «, » (Cookie: через «; »).
 */
final class ParsedRequest
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $target,
        public readonly string $path,
        public readonly string $query,
        public readonly string $version,
        public readonly array $headers,
        public readonly string $body,
        public readonly bool $keepAlive,
    ) {}

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }
}
