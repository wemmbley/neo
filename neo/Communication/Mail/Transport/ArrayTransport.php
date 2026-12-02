<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Transport;

use Neo\Communication\Mail\Message;

/** Копит письма в памяти: для тестов (`Mail::mailer('array')`, `Mail::sent()`). */
final class ArrayTransport implements Transport
{
    /** @var list<Message> */
    private array $messages = [];

    public function send(Message $message, string $mime): void
    {
        $this->messages[] = $message;
    }

    /** @return list<Message> */
    public function messages(): array
    {
        return $this->messages;
    }

    public function flush(): void
    {
        $this->messages = [];
    }
}
