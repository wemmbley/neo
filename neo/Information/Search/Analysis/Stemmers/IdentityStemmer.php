<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis\Stemmers;

use Neo\Information\Search\Contracts\StemmerContract;

/**
 * Не меняет слово. Используется для языков, у которых стеммера нет:
 * такой текст ищется по точным формам слов.
 */
final class IdentityStemmer implements StemmerContract
{
    public function __construct(private readonly string $language = '*') {}

    public function language(): string
    {
        return $this->language;
    }

    public function stem(string $word): string
    {
        return $word;
    }
}
