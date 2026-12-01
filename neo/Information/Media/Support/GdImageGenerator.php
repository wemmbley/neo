<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Media\Contracts\ImageGenerator;

/** Растровые форматы, которые умеет читать Storage\Image (GD): основа и есть сам файл. */
final class GdImageGenerator implements ImageGenerator
{
    private const SUPPORTED = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function supports(string $mime): bool
    {
        return in_array(strtolower($mime), self::SUPPORTED, true);
    }

    public function generate(string $binary, string $mime): string
    {
        return $binary;
    }
}
