<?php

declare(strict_types=1);

namespace Neo\Information\Logger\Channels;

use Neo\Information\Logger\Drivers\Basic\ReportDriverContract;
use Throwable;

/**
 * Пишет исключение в лог через указанный драйвер.
 * Конфиг: ['channel' => 'file', 'driver' => 'daily', 'level' => 'error'].
 */
class FileReportChannel extends BasicReportChannel implements ContextualReportChannel
{
    /** @param array<string, mixed> $config */
    public function __construct(
        protected ReportDriverContract $driver,
        array $config = []
    ) {
        parent::__construct($config);
    }

    public function send(Throwable $exception): void
    {
        $this->sendWithContext($exception, []);
    }

    /**
     * Контекст запроса (ip, method, path, user_agent) идёт в ту же JSON-часть строки, что и исключение:
     *   [2026-12-02 10:00:00] error: Server Error {"ip":"203.0.113.7","method":"POST","path":"/api/pay","exception":{...}}
     * IP стоит первым ключом, чтобы по логу можно было искать `grep '"ip":"203.0.113.7"'`.
     */
    public function sendWithContext(Throwable $exception, array $context): void
    {
        $level = $this->config['level'] ?? 'error';

        // Подробности (класс, файл, строка, трейс) добавит нормализатор драйвера.
        $this->driver->log($level, $exception->getMessage(), $context + ['exception' => $exception]);
    }
}