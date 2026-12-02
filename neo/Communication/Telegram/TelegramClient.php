<?php

declare(strict_types=1);

namespace Neo\Communication\Telegram;

use InvalidArgumentException;

/**
 * Минимальный клиент Telegram Bot API (sendMessage и произвольные методы).
 *
 * Один клиент на всё: канал репортинга логов, драйвер лога и канал уведомлений.
 * Работает на ext-curl (она есть в requires), без контейнера и без Http-фасада:
 * репортёр ошибок не должен зависеть от того, что именно сейчас сломалось.
 *
 *   $bot = new TelegramClient($token, $chatId);
 *   $bot->sendMessage('Деплой завершён');
 *   $bot->sendMessage('<b>Привет</b>', options: ['parse_mode' => 'HTML']);
 */
final class TelegramClient
{
    /** Лимит Telegram на длину одного сообщения. */
    public const int MAX_LENGTH = 4096;

    public function __construct(
        private readonly string $token,
        private readonly string $chatId = '',
        private readonly float $timeout = 5.0,
        private readonly string $apiUrl = 'https://api.telegram.org',
    ) {
        if (trim($token) === '') {
            throw new InvalidArgumentException('Telegram: не задан токен бота (TELEGRAM_BOT_TOKEN).');
        }
    }

    /**
     * Собирает клиент из массива настроек: token, chat_id, timeout, api_url.
     *
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            (string) ($config['token'] ?? ''),
            (string) ($config['chat_id'] ?? ''),
            (float) ($config['timeout'] ?? 5.0),
            (string) ($config['api_url'] ?? 'https://api.telegram.org'),
        );
    }

    /**
     * @param array<string, mixed> $options parse_mode, disable_notification, reply_markup (массив), ...
     *
     * @return array<string, mixed> поле result ответа Telegram
     */
    public function sendMessage(string $text, ?string $chatId = null, array $options = []): array
    {
        $chatId = ($chatId !== null && $chatId !== '') ? $chatId : $this->chatId;

        if ($chatId === '') {
            throw new InvalidArgumentException('Telegram: не задан chat_id (TELEGRAM_CHAT_ID).');
        }

        if (isset($options['reply_markup']) && is_array($options['reply_markup'])) {
            $options['reply_markup'] = json_encode($options['reply_markup'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $payload = [
            'chat_id' => $chatId,
            'text' => mb_substr($text, 0, self::MAX_LENGTH),
            'disable_web_page_preview' => 'true',
        ] + $options;

        return $this->request('sendMessage', $payload);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function request(string $method, array $payload = []): array
    {
        $url = rtrim($this->apiUrl, '/') . '/bot' . $this->token . '/' . $method;

        $body = function_exists('curl_init')
            ? $this->viaCurl($url, $payload)
            : $this->viaStream($url, $payload);

        $decoded = $body === null ? null : json_decode($body, true);

        if (!is_array($decoded)) {
            throw new TelegramException("Telegram: запрос '{$method}' не получил корректный ответ.");
        }

        if (($decoded['ok'] ?? false) !== true) {
            $description = is_string($decoded['description'] ?? null) ? $decoded['description'] : 'неизвестная ошибка';

            throw new TelegramException("Telegram: запрос '{$method}' отклонён: {$description}");
        }

        return is_array($decoded['result'] ?? null) ? $decoded['result'] : [];
    }

    /** @param array<string, mixed> $payload */
    private function viaCurl(string $url, array $payload): ?string
    {
        $handle = curl_init($url);

        if ($handle === false) {
            return null;
        }

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($this->timeout * 1000),
            CURLOPT_TIMEOUT_MS => (int) ($this->timeout * 1000),
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        $body = curl_exec($handle);
        unset($handle); // curl_close() в PHP 8.5 помечен устаревшим и ничего не делает

        return is_string($body) ? $body : null;
    }

    /** @param array<string, mixed> $payload */
    private function viaStream(string $url, array $payload): ?string
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($payload),
            'timeout' => $this->timeout,
            'ignore_errors' => true,
        ]]);

        $body = @file_get_contents($url, false, $context);

        return is_string($body) ? $body : null;
    }
}
