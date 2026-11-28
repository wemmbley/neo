<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Transport;

use Neo\Network\Http\Client\Exceptions\HttpClientException;
use Neo\Network\Http\Client\PreparedRequest;
use Neo\Network\Http\Client\RawResponse;

/**
 * Отправляет один запрос и возвращает ответ.
 *
 * Контракт: либо вернуть RawResponse с проверенным статусом, либо бросить исключение.
 * Возвращать «примерно ответ» (статус 0, догадку, 200 по умолчанию) запрещено.
 */
interface Transport
{
    /** @throws HttpClientException */
    public function send(PreparedRequest $request): RawResponse;
}
