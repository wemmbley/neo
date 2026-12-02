<?php

declare(strict_types=1);

namespace Neo\Information\Logger\Channels;

use InvalidArgumentException;
use Neo\Communication\Telegram\Jobs\SendTelegramMessageJob;
use Neo\Communication\Telegram\TelegramClient;
use Neo\Foundation\Queue\QueueManager;
use Throwable;

/**
 * Отправляет описание исключения в Telegram-чат.
 *
 * Конфиг канала (app/Config/Logger.php, значения берутся из .env):
 *
 *   'telegram' => [
 *       'channel'    => 'telegram',
 *       'enabled'    => env('LOG_TELEGRAM_ENABLED', false),
 *       'token'      => env('LOG_TELEGRAM_TOKEN', env('TELEGRAM_BOT_TOKEN')),
 *       'chat_id'    => env('LOG_TELEGRAM_CHAT_ID', env('TELEGRAM_CHAT_ID')),
 *       'app'        => env('APP_NAME', 'Neo'),
 *       'timeout'    => 3,       // секунд на запрос к API
 *       'throttle'   => 60,      // не слать одну и ту же ошибку чаще раза в N секунд (0 = без ограничений)
 *       'trace'      => 5,       // сколько кадров стека добавлять (0 = без стека)
 *       'via'        => 'sync',  // sync | queue: queue отправляет через очередь/брокер, не тормозя запрос
 *       'connection' => null,    // соединение очереди для via=queue (null = по умолчанию)
 *       'queue'      => 'logs',  // имя очереди для via=queue
 *   ]
 *
 * Если очередь недоступна, сообщение уходит синхронно: репортёр не имеет права терять ошибки.
 */
class TelegramReportChannel extends BasicReportChannel
{
    /** Запас под HTML-разметку: лимит Telegram 4096, берём меньше. */
    private const int BUDGET = 3900;

    /** @var array<string, int> подпись ошибки => время последней отправки */
    private array $recent = [];

    /** @param array<string, mixed> $config */
    public function __construct(array $config = [])
    {
        foreach (['token', 'chat_id'] as $key) {
            if (empty($config[$key])) {
                throw new InvalidArgumentException("Telegram channel requires '{$key}'.");
            }
        }

        parent::__construct($config);
    }

    public function send(Throwable $exception): void
    {
        if ($this->throttled($exception)) {
            return;
        }

        $this->deliver($this->format($exception));
    }

    /** Произвольное сообщение в тот же чат: `Log::channel('telegram')->message('Деплой завершён')`. */
    public function message(string $text): void
    {
        $this->deliver(['text' => mb_substr($text, 0, TelegramClient::MAX_LENGTH), 'options' => []]);
    }

    /**
     * @param array{text: string, options: array<string, mixed>} $message
     */
    protected function deliver(array $message): void
    {
        if (($this->config['via'] ?? 'sync') === 'queue' && $this->enqueue($message)) {
            return;
        }

        $this->client()->sendMessage($message['text'], null, $message['options']);
    }

    /**
     * @param array{text: string, options: array<string, mixed>} $message
     */
    protected function enqueue(array $message): bool
    {
        if (!class_exists(QueueManager::class)) {
            return false;
        }

        try {
            $job = new SendTelegramMessageJob('logger.channels.' . ($this->config['name'] ?? 'telegram'), $message['text'], null, $message['options']);
            $job->connection = isset($this->config['connection']) ? (string) $this->config['connection'] : null;
            $job->queue = (string) ($this->config['queue'] ?? 'logs');

            kernel(QueueManager::class)->dispatch($job);

            return true;
        } catch (Throwable) {
            return false; // очередь недоступна: отправим напрямую
        }
    }

    protected function client(): TelegramClient
    {
        return TelegramClient::fromConfig($this->config);
    }

    /**
     * @return array{text: string, options: array<string, mixed>}
     */
    protected function format(Throwable $e): array
    {
        $app = trim((string) ($this->config['app'] ?? ''));
        $env = trim((string) ($this->config['env'] ?? ''));
        $head = '🚨 <b>' . $this->e(($app !== '' ? $app : 'App') . ($env !== '' ? " · {$env}" : '')) . '</b>';

        $frames = [];
        $limit = max(0, (int) ($this->config['trace'] ?? 5));

        foreach (array_slice($e->getTrace(), 0, $limit) as $i => $frame) {
            $where = isset($frame['file']) ? $frame['file'] . ':' . ($frame['line'] ?? '?') : '[internal]';
            $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
            $frames[] = '#' . $i . ' ' . mb_substr($where . ' ' . $call, 0, 220);
        }

        # Режем сообщение и стек, пока HTML (после экранирования) не поместится в лимит Telegram.
        $messageLimit = 1500;

        do {
            $text = $head . "\n"
                . '<b>' . $this->e($e::class) . '</b>' . "\n"
                . '<code>' . $this->e(mb_substr($e->getMessage(), 0, $messageLimit)) . '</code>' . "\n"
                . '<code>' . $this->e($e->getFile() . ':' . $e->getLine()) . '</code>'
                . ($frames !== [] ? "\n\n<pre>" . $this->e(implode("\n", $frames)) . '</pre>' : '');

            if (mb_strlen($text) <= self::BUDGET) {
                break;
            }

            if ($frames !== []) {
                array_pop($frames);
            } else {
                $messageLimit = (int) ($messageLimit / 2);
            }
        } while ($messageLimit > 20);

        return ['text' => $text, 'options' => ['parse_mode' => 'HTML']];
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Защита от потока одинаковых ошибок: бот не должен получить бан за флуд. */
    private function throttled(Throwable $e): bool
    {
        $window = (int) ($this->config['throttle'] ?? 60);

        if ($window <= 0) {
            return false;
        }

        $now = time();
        $signature = $e::class . '|' . $e->getFile() . '|' . $e->getLine();

        if (isset($this->recent[$signature]) && $now - $this->recent[$signature] < $window) {
            return true;
        }

        if (count($this->recent) > 500) {
            $this->recent = array_filter($this->recent, static fn (int $at): bool => $now - $at < 3600);
        }

        $this->recent[$signature] = $now;

        return false;
    }
}
