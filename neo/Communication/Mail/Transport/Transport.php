<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Transport;

use Neo\Communication\Mail\Message;

/** Способ доставки письма: SMTP, лог, массив (для тестов) или свой. */
interface Transport
{
    /**
     * @param string $mime Готовое письмо (заголовки + тело), собранное MimeBuilder.
     */
    public function send(Message $message, string $mime): void;
}
