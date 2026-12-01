<?php

declare(strict_types=1);

namespace Neo\Information\Media\Exceptions;

/** Файл больше лимита (media.max_file_size или лимита коллекции). */
final class FileIsTooBig extends MediaException
{
    public static function limit(int $size, int $max): self
    {
        return new self("Файл слишком большой: {$size} байт при лимите {$max}.");
    }
}
