<?php

declare(strict_types=1);

namespace Neo\Information\Media\Exceptions;

/** Тип файла (mime по содержимому или расширение) запрещён. */
final class FileTypeNotAllowed extends MediaException
{
    public static function mime(string $mime): self
    {
        return new self("Тип файла [{$mime}] запрещён.");
    }

    public static function extension(string $extension): self
    {
        return new self("Расширение [.{$extension}] запрещено.");
    }
}
