<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Performance;

use RuntimeException;

/**
 * Демон мониторинга (php cli serve:monitor) недоступен.
 *
 * getMessage() это короткая причина: connect (соединение не установлено), timeout (демон не ответил вовремя),
 * auth (токен отклонён), error (прочее). $detail: техническое сообщение клиента для показа администратору.
 */
final class MonitorUnavailable extends RuntimeException
{
    public function __construct(string $reason, public readonly string $detail = '')
    {
        parent::__construct($reason);
    }
}
