<?php

declare(strict_types=1);

namespace Neo\Foundation\Queue;

use Neo\Foundation\Queue\Exceptions\QueueException;
use Throwable;

/**
 * Формат задачи в очереди: JSON-конверт с сериализованной задачей внутри и подписью HMAC.
 *
 * Подпись нужна потому, что unserialize() чужих данных опасен, а очередь может лежать в общей БД
 * или в сетевом брокере. Воркер десериализует только то, что подписано ключом приложения (APP_KEY).
 * Если ключ пуст, подпись отключена (подходит только для локальной разработки).
 */
final class Payload
{
    /**
     * @return string JSON-конверт
     */
    public static function make(Job $job, string $key): string
    {
        try {
            $data = base64_encode(serialize($job));
        } catch (Throwable $e) {
            throw new QueueException(
                'Задачу ' . $job::class . ' нельзя сериализовать: уберите из свойств замыкания, ресурсы и соединения (' . $e->getMessage() . ').',
                0,
                $e,
            );
        }

        $envelope = [
            'uuid' => self::uuid(),
            'job' => $job::class,
            'tries' => $job->tries,
            'backoff' => $job->backoff,
            'timeout' => $job->timeout,
            'created' => time(),
            'data' => $data,
        ];

        $envelope['sig'] = self::signature($envelope, $key);

        return json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(string $payload): array
    {
        $envelope = json_decode($payload, true);

        if (!is_array($envelope) || !isset($envelope['job'], $envelope['data'], $envelope['uuid']) || !is_string($envelope['data'])) {
            throw new QueueException('Некорректная задача в очереди: не удалось разобрать конверт.');
        }

        return $envelope;
    }

    /**
     * Проверяет подпись и восстанавливает задачу.
     *
     * @param array<string, mixed> $envelope
     */
    public static function instantiate(array $envelope, string $key): Job
    {
        $expected = self::signature($envelope, $key);

        if ($key !== '' && !hash_equals($expected, (string) ($envelope['sig'] ?? ''))) {
            throw new QueueException('Подпись задачи не совпадает: данные изменены или подписаны другим APP_KEY.');
        }

        $raw = base64_decode((string) $envelope['data'], true);

        if ($raw === false) {
            throw new QueueException('Тело задачи повреждено (base64).');
        }

        $job = @unserialize($raw, ['allowed_classes' => true]);

        if (!$job instanceof Job) {
            throw new QueueException('Из очереди восстановлен не Job: класс удалён или переименован (' . ($envelope['job'] ?? '?') . ').');
        }

        return $job;
    }

    /**
     * @param array<string, mixed> $envelope
     */
    private static function signature(array $envelope, string $key): string
    {
        if ($key === '') {
            return '';
        }

        return hash_hmac('sha256', ($envelope['uuid'] ?? '') . '|' . ($envelope['job'] ?? '') . '|' . ($envelope['data'] ?? ''), $key);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
