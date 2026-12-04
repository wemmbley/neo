<?php

declare(strict_types=1);

namespace Neo\Information\Logger\Channels;

use Throwable;

/**
 * Канал, которому менеджер логов передаёт контекст ошибки (IP клиента, метод и путь запроса).
 *
 * Отдельный интерфейс, а не новый параметр ReportChannelContract::send(): так пользовательские каналы,
 * написанные раньше, продолжают работать без правок (для них вызывается обычный send()).
 */
interface ContextualReportChannel extends ReportChannelContract
{
    /** @param array<string, mixed> $context ip, method, path, user_agent: то, что известно о запросе */
    public function sendWithContext(Throwable $exception, array $context): void;
}
