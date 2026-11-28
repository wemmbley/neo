<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

use Throwable;

/**
 * HTTP-ответа нет вообще: cURL не смог выполнить обмен (DNS, соединение, TLS, обрыв, таймаут).
 * Это именно «ответа нет», а не «ответ с ошибкой»: для 4xx/5xx см. RequestException.
 */
class ConnectionException extends HttpClientException
{
    /** cURL-ошибки, при которых запрос гарантированно не дошёл до сервера (DNS, отказ в соединении). */
    private const NOT_SENT = [6, 7];

    public function __construct(
        string $message,
        public readonly int $curlErrno = 0,
        public readonly string $url = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $curlErrno, $previous);
    }

    /** Можно ли повторить даже неидемпотентный запрос (POST/PATCH): сервер его точно не получил. */
    public function isSafeToRetry(): bool
    {
        return in_array($this->curlErrno, self::NOT_SENT, true);
    }
}
