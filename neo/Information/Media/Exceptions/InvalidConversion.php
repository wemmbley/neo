<?php

declare(strict_types=1);

namespace Neo\Information\Media\Exceptions;

/** Некорректное описание или применение конверсии. */
final class InvalidConversion extends MediaException
{
    public static function unsupportedFormat(string $format): self
    {
        return new self("Формат [{$format}] не поддерживается конверсиями (jpg, png, webp).");
    }
}
