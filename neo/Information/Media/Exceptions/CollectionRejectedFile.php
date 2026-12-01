<?php

declare(strict_types=1);

namespace Neo\Information\Media\Exceptions;

/** Коллекция не приняла файл (acceptsMimeTypes / acceptsFile / maxFileSize). */
final class CollectionRejectedFile extends MediaException
{
    public static function for(string $collection, string $reason): self
    {
        return new self("Коллекция [{$collection}] не принимает файл: {$reason}");
    }
}
