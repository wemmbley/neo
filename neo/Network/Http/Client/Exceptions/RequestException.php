<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

use Neo\Network\Http\Client\Response;
use Neo\Network\Http\Client\Support\Url;

/**
 * Сервер ответил статусом 4xx/5xx. Ответ целиком доступен через `$e->response`.
 * Код исключения равен HTTP-статусу.
 */
class RequestException extends HttpClientException
{
    /** Сколько символов тела попадает в сообщение исключения. */
    private const BODY_PREVIEW = 200;

    public function __construct(public readonly Response $response)
    {
        parent::__construct(self::describe($response), $response->status());
    }

    private static function describe(Response $response): string
    {
        $request = $response->request();
        $body = trim($response->body());
        $preview = mb_substr($body, 0, self::BODY_PREVIEW);

        if (mb_strlen($body) > self::BODY_PREVIEW) {
            $preview .= '… (обрезано)';
        }

        # В сообщение (а значит и в логи) не должны попадать query-параметры и логин с паролем из URL.
        return sprintf(
            'HTTP %d %s: %s %s%s',
            $response->status(),
            $response->reason(),
            $request->method,
            Url::safe($request->url),
            $preview === '' ? '' : "\n" . $preview,
        );
    }
}
