<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Transport;

use Neo\Communication\Mail\Message;

/**
 * Пишет письмо целиком в файл вместо отправки: для разработки (`MAIL_MAILER=log`).
 * Файл по умолчанию app/Storage/Logs/mail.log.
 */
final class LogTransport implements Transport
{
    public function __construct(private readonly string $path) {}

    public function send(Message $message, string $mime): void
    {
        $dir = dirname($this->path);

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        file_put_contents(
            $this->path,
            '[' . date('Y-m-d H:i:s') . "] ----------------------------------------\r\n" . $mime . "\r\n",
            FILE_APPEND | LOCK_EX,
        );
    }
}
