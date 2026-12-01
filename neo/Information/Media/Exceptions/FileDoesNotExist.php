<?php

declare(strict_types=1);

namespace Neo\Information\Media\Exceptions;

/** Источник файла не найден, не читается или это не файл. */
final class FileDoesNotExist extends MediaException
{
    public static function at(string $path): self
    {
        return new self("Файл [{$path}] не существует или недоступен для чтения.");
    }
}
