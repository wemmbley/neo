<?php

declare(strict_types=1);

namespace Neo\Information\Logger\Drivers;

use Neo\Communication\Telegram\TelegramClient;
use Neo\Information\Logger\Drivers\Basic\BasicReportDriver;
use Throwable;

/**
 * Драйвер лога: записи уровня `level` и выше (по умолчанию error) уходят в Telegram.
 * Удобно как участник стека: 'alerts' => ['driver' => 'stack', 'drivers' => ['daily', 'tg']].
 *
 *   'tg' => ['driver' => 'telegram', 'token' => env('TELEGRAM_BOT_TOKEN'), 'chat_id' => env('TELEGRAM_CHAT_ID'), 'level' => 'error']
 *
 * Сбой Telegram не должен ронять приложение, поэтому ошибки отправки гасятся.
 */
class TelegramReportDriver extends BasicReportDriver
{
    /** @param array<string, mixed> $config */
    public function __construct(array $config = [])
    {
        parent::__construct($config + ['level' => 'error']);
    }

    protected function write(string $level, string $message, array $context = []): void
    {
        $app = trim((string) ($this->config['app'] ?? ''));
        $text = ($app !== '' ? "[{$app}] " : '') . strtoupper($level) . ': ' . $message;

        if (($context['exception'] ?? null) instanceof Throwable) {
            $e = $context['exception'];
            $text .= "\n" . $e::class . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine();
        }

        try {
            TelegramClient::fromConfig($this->config)->sendMessage($text);
        } catch (Throwable) {
            // Лог не должен падать из-за недоступного Telegram.
        }
    }
}
