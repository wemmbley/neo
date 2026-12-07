<?php

declare(strict_types=1);

namespace Modules\Admin\Explorer;

/** Ошибка действия в проводнике: текст показывается пользователю, code это HTTP-статус ответа. */
final class ExplorerException extends \RuntimeException
{
    public function __construct(string $message, private readonly int $status = 422)
    {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->status;
    }
}
