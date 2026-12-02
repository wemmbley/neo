<?php

declare(strict_types=1);

namespace Neo\Communication\Telegram\Jobs;

use Neo\Communication\Telegram\TelegramClient;
use Neo\Foundation\Queue\Job;

/**
 * Отправляет сообщение в Telegram из очереди (или через брокер).
 *
 * Токен в задачу НЕ кладётся (иначе он осел бы в таблице jobs и в брокере):
 * хранится только путь к настройкам, например 'logger.channels.telegram' или 'telegram'.
 */
final class SendTelegramMessageJob extends Job
{
    public int $tries = 3;

    /** @var int|list<int> */
    public int|array $backoff = [5, 30, 120];

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        public string $configPath,
        public string $text,
        public ?string $chatId = null,
        public array $options = [],
    ) {}

    public function handle(): void
    {
        $config = (array) config($this->configPath, []);

        TelegramClient::fromConfig($config)->sendMessage($this->text, $this->chatId, $this->options);
    }
}
