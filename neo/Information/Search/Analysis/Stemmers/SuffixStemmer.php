<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis\Stemmers;

use Neo\Information\Search\Contracts\StemmerContract;

/**
 * Основа для стеммеров, которые отрезают окончания (семейство Snowball).
 *
 * Все позиции здесь байтовые: для валидного UTF-8 окончание, найденное побайтово,
 * всегда начинается на границе символа, поэтому mb_* не нужен, а стемминг идёт в разы быстрее.
 */
abstract class SuffixStemmer implements StemmerContract
{
    /**
     * Сортирует окончания от длинных к коротким: так первое совпадение
     * в longest() оказывается самым длинным.
     *
     * @param list<string> $endings
     * @return list<string>
     */
    protected static function sorted(array $endings): array
    {
        usort($endings, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $endings;
    }

    /**
     * Самое длинное окончание из списка, которым оканчивается слово
     * и которое целиком лежит правее позиции $from.
     *
     * @param list<string> $endings отсортированы через sorted()
     */
    protected static function longest(string $word, array $endings, int $from = 0): ?string
    {
        $length = strlen($word);

        foreach ($endings as $ending) {
            $size = strlen($ending);
            $start = $length - $size;

            if ($start < $from) {
                continue;
            }

            if (substr_compare($word, $ending, $start, $size) === 0) {
                return $ending;
            }
        }

        return null;
    }

    /**
     * Слово без последних $bytes байт.
     */
    protected static function chop(string $word, int $bytes): string
    {
        return $bytes === 0 ? $word : substr($word, 0, -$bytes);
    }
}
