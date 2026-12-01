<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis;

/**
 * Разбивает текст на слова: приводит к нижнему регистру и режет по всему, что не буква и не цифра.
 *
 * Внутри слова остаются апострофы («п'ять», «don't»): все их варианты (’ ʼ ` ´ ‘) сводятся к обычному «'».
 * Дефис разделяет слова («жовто-блакитний» → два слова). Слишком длинные «слова» (хеши, base64)
 * обрезаются до $maxLength символов, чтобы не раздувать индекс.
 */
final class Tokenizer
{
    public function __construct(private readonly int $maxLength = 64) {}

    /**
     * @return list<string>
     */
    public function tokenize(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $text = str_replace(['’', 'ʼ', '`', '´', '‘'], "'", mb_strtolower($text, 'UTF-8'));

        if (preg_match_all("/[\p{L}\p{N}\p{M}]+(?:'[\p{L}\p{N}\p{M}]+)*/u", $text, $matches) === false) {
            return [];
        }

        $tokens = $matches[0];

        foreach ($tokens as $i => $token) {
            if (mb_strlen($token, 'UTF-8') > $this->maxLength) {
                $tokens[$i] = mb_substr($token, 0, $this->maxLength, 'UTF-8');
            }
        }

        return $tokens;
    }
}
