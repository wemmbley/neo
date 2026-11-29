<?php

declare(strict_types=1);

namespace Neo\Network\Http\Contracts;

use Neo\Network\Http\Request;
use Neo\Network\Http\Response;

/**
 * Наблюдатель за запросами ядра: мониторинг, трассировка. Ядро вызывает его из {@see \Neo\Network\Http\HttpKernel::serve()},
 * если он подключён, и ничего не делает, если нет. Реализация не должна бросать исключения.
 */
interface RequestObserverContract
{
    /** Запрос начался. Возвращённый токен приходит в emitted() и finished() того же запроса. */
    public function begin(): object;

    /** Ответ отправлен клиенту (дальше может идти terminate()). */
    public function emitted(object $token): void;

    /** Запрос закончен целиком. $response = null, если обработка прервалась. */
    public function finished(object $token, Request $request, ?Response $response): void;
}
