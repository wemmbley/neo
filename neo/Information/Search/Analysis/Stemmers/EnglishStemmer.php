<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis\Stemmers;

/**
 * Английский стеммер: собственный порт актуального алгоритма Snowball English (Porter2)
 * (https://snowballstem.org/algorithms/english/stemmer.html, исходник english.sbl).
 *
 * Правила Snowball:
 *  - самое длинное окончание из списка выбирается ДО проверки областей R1/R2;
 *    если оно в нужной области не лежит, шаг не срабатывает, более короткое не пробуется;
 *  - позиции R1/R2 считаются один раз, до начала шагов.
 *
 * Работает побайтово: гласные и окончания алгоритма это ASCII, остальные символы негласные.
 */
final class EnglishStemmer extends SuffixStemmer
{
    /** Слова-исключения: целиком совпавшее слово заменяется (или остаётся прежним). */
    private const array EXCEPTIONS = [
        'skis' => 'ski', 'skies' => 'sky',
        'idly' => 'idl', 'gently' => 'gentl', 'ugly' => 'ugli', 'early' => 'earli', 'only' => 'onli', 'singly' => 'singl',
        'sky' => 'sky', 'news' => 'news', 'howe' => 'howe',
        'atlas' => 'atlas', 'cosmos' => 'cosmos', 'bias' => 'bias', 'andes' => 'andes',
    ];

    /** Начала слов, после которых сразу начинается R1 (generate, communism, university...). */
    private const array R1_PREFIXES = ['gener', 'commun', 'arsen', 'past', 'univers', 'later', 'emerg', 'organ', 'inter'];

    private const array DOUBLES = ['bb', 'dd', 'ff', 'gg', 'mm', 'nn', 'pp', 'rr', 'tt'];

    /** Слова вида «inning», «outing»: «-ing» у них не отрезается. */
    private const array ING_KEEP = ['inn', 'out', 'cann', 'herr', 'earr', 'even'];

    /** Буквы, после которых на шаге 2 отбрасывается «li». */
    private const string VALID_LI = 'cdeghkmnrt';

    /** @var array<string, list<string>>|null */
    private static ?array $lists = null;

    public function language(): string
    {
        return 'en';
    }

    public function stem(string $word): string
    {
        if (isset(self::EXCEPTIONS[$word])) {
            return self::EXCEPTIONS[$word];
        }

        if (strlen($word) < 3 || mb_strlen($word, 'UTF-8') < 3) {
            return $word;
        }

        # Начальный апостроф отбрасывается. «y» в начале слова и после гласной считается согласной («Y»).
        if ($word[0] === "'") {
            $word = substr($word, 1);
        }

        if ($word !== '' && $word[0] === 'y') {
            $word[0] = 'Y';
        }

        for ($i = 1, $n = strlen($word); $i < $n; $i++) {
            if ($word[$i] === 'y' && $this->isVowel($word[$i - 1])) {
                $word[$i] = 'Y';
            }
        }

        [$r1, $r2] = $this->regions($word);

        $word = $this->step1a($word);
        $word = $this->step1b($word, $r1);
        $word = $this->step1c($word);
        $word = $this->step2($word, $r1);
        $word = $this->step3($word, $r1, $r2);
        $word = $this->step4($word, $r2);
        $word = $this->step5($word, $r1, $r2);

        return strtr($word, 'Y', 'y');
    }

    /**
     * Границы R1 и R2 в байтах.
     *
     * @return array{0: int, 1: int}
     */
    private function regions(string $word): array
    {
        $length = strlen($word);
        $r1 = null;

        foreach (self::R1_PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix)) {
                $r1 = strlen($prefix);

                break;
            }
        }

        $r1 ??= $this->regionEnd($word, 0);

        return [$r1, $r1 >= $length ? $length : $this->regionEnd($word, $r1)];
    }

    /**
     * Позиция сразу после первой согласной, которая идёт за гласной, начиная с $from.
     * Если такой нет, конец слова.
     */
    private function regionEnd(string $word, int $from): int
    {
        if (preg_match('/[aeiouy][^aeiouy]/', $word, $m, PREG_OFFSET_CAPTURE, $from) !== 1) {
            return strlen($word);
        }

        return $m[0][1] + 2;
    }

    private function isVowel(string $char): bool
    {
        return $char !== '' && str_contains('aeiouy', $char);
    }

    private function containsVowel(string $part): bool
    {
        return preg_match('/[aeiouy]/', $part) === 1;
    }

    /**
     * Короткий слог в конце слова (shortv в english.sbl).
     */
    private function endsInShortSyllable(string $word): bool
    {
        $length = strlen($word);

        if (str_ends_with($word, 'past')) {
            return true;
        }

        if ($length === 2) {
            return $this->isVowel($word[0]) && !$this->isVowel($word[1]);
        }

        if ($length < 3) {
            return false;
        }

        $last = $word[$length - 1];

        return !$this->isVowel($last)
            && !str_contains('wxY', $last)
            && $this->isVowel($word[$length - 2])
            && !$this->isVowel($word[$length - 3]);
    }

    private function step1a(string $word): string
    {
        $ending = self::longest($word, ["'s'", "'s", "'"]);

        if ($ending !== null) {
            $word = self::chop($word, strlen($ending));
        }

        $ending = self::longest($word, ['sses', 'ied', 'ies', 'us', 'ss', 's']);

        return match ($ending) {
            'sses' => self::chop($word, 2),
            'ied', 'ies' => strlen($word) - 3 >= 2 ? self::chop($word, 3) . 'i' : self::chop($word, 3) . 'ie',
            # «s» уходит, если до неё (не считая соседней буквы) есть гласная.
            's' => $this->containsVowel(substr($word, 0, -2)) ? self::chop($word, 1) : $word,
            default => $word,
        };
    }

    private function step1b(string $word, int $r1): string
    {
        $ending = self::longest($word, ['eedly', 'ingly', 'edly', 'eed', 'ing', 'ed']);

        if ($ending === null) {
            return $word;
        }

        $stem = self::chop($word, strlen($ending));

        if ($ending === 'eed' || $ending === 'eedly') {
            if (strlen($stem) < $r1 || in_array($stem, ['proc', 'exc', 'succ'], true)) {
                return $word;
            }

            return $stem . 'ee';
        }

        if ($ending === 'ing') {
            # dying → die, lying → lie, tying → tie, vying → vie.
            if (strlen($stem) === 2 && $stem[1] === 'y' && !$this->isVowel($stem[0])) {
                return $stem[0] . 'ie';
            }

            # inning, outing, canning, herring, earring, evening остаются как есть.
            if (in_array($stem, self::ING_KEEP, true)) {
                return $word;
            }
        }

        if (!$this->containsVowel($stem)) {
            return $word;
        }

        $tail = substr($stem, -2);

        if ($tail === 'at' || $tail === 'bl' || $tail === 'iz') {
            return $stem . 'e';
        }

        if (in_array($tail, self::DOUBLES, true)) {
            # Слово из одной гласной (a, e, o) и удвоенной согласной, например «add», не трогаем.
            if (strlen($stem) === 3 && str_contains('aeo', $stem[0])) {
                return $stem;
            }

            return self::chop($stem, 1);
        }

        return strlen($stem) === $r1 && $this->endsInShortSyllable($stem) ? $stem . 'e' : $stem;
    }

    private function step1c(string $word): string
    {
        $length = strlen($word);

        if ($length >= 3
            && ($word[$length - 1] === 'y' || $word[$length - 1] === 'Y')
            && !$this->isVowel($word[$length - 2])
        ) {
            return substr($word, 0, -1) . 'i';
        }

        return $word;
    }

    private function step2(string $word, int $r1): string
    {
        $ending = self::longest($word, self::lists()['step2']);

        if ($ending === null) {
            return $word;
        }

        $stem = self::chop($word, strlen($ending));

        if (strlen($stem) < $r1) {
            return $word;
        }

        return match ($ending) {
            'tional' => $stem . 'tion',
            'enci' => $stem . 'ence',
            'anci' => $stem . 'ance',
            'abli' => $stem . 'able',
            'entli' => $stem . 'ent',
            'izer', 'ization' => $stem . 'ize',
            'ational', 'ation', 'ator' => $stem . 'ate',
            'alism', 'aliti', 'alli' => $stem . 'al',
            'fulness', 'fulli' => $stem . 'ful',
            'ousli', 'ousness' => $stem . 'ous',
            'iveness', 'iviti' => $stem . 'ive',
            'biliti', 'bli' => $stem . 'ble',
            'ogist' => $stem . 'og',
            'ogi' => str_ends_with($stem, 'l') ? $stem . 'og' : $word,
            'lessli' => $stem . 'less',
            'li' => $stem !== '' && str_contains(self::VALID_LI, $stem[strlen($stem) - 1]) ? $stem : $word,
            default => $word,
        };
    }

    private function step3(string $word, int $r1, int $r2): string
    {
        $ending = self::longest($word, self::lists()['step3']);

        if ($ending === null) {
            return $word;
        }

        $stem = self::chop($word, strlen($ending));

        if (strlen($stem) < $r1) {
            return $word;
        }

        return match ($ending) {
            'tional' => $stem . 'tion',
            'ational' => $stem . 'ate',
            'alize' => $stem . 'al',
            'icate', 'iciti', 'ical' => $stem . 'ic',
            'ful', 'ness' => $stem,
            'ative' => strlen($stem) >= $r2 ? $stem : $word,
            default => $word,
        };
    }

    private function step4(string $word, int $r2): string
    {
        $ending = self::longest($word, self::lists()['step4']);

        if ($ending === null) {
            return $word;
        }

        $stem = self::chop($word, strlen($ending));

        if (strlen($stem) < $r2) {
            return $word;
        }

        if ($ending === 'ion') {
            return $stem !== '' && ($stem[strlen($stem) - 1] === 's' || $stem[strlen($stem) - 1] === 't') ? $stem : $word;
        }

        return $stem;
    }

    private function step5(string $word, int $r1, int $r2): string
    {
        $length = strlen($word);
        $last = $word[$length - 1];

        if ($last === 'e') {
            $stem = substr($word, 0, -1);

            if ($length - 1 >= $r2) {
                return $stem;
            }

            return $length - 1 >= $r1 && !$this->endsInShortSyllable($stem) ? $stem : $word;
        }

        if ($last === 'l' && $length - 1 >= $r2 && $length >= 2 && $word[$length - 2] === 'l') {
            return substr($word, 0, -1);
        }

        return $word;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function lists(): array
    {
        return self::$lists ??= [
            'step2' => self::sorted([
                'tional', 'enci', 'anci', 'abli', 'entli', 'izer', 'ization', 'ational', 'ation', 'ator', 'alism',
                'aliti', 'alli', 'fulness', 'ousli', 'ousness', 'iveness', 'iviti', 'biliti', 'bli', 'ogist', 'ogi',
                'fulli', 'lessli', 'li',
            ]),
            'step3' => self::sorted(['tional', 'ational', 'alize', 'icate', 'iciti', 'ical', 'ful', 'ness', 'ative']),
            'step4' => self::sorted([
                'al', 'ance', 'ence', 'er', 'ic', 'able', 'ible', 'ant', 'ement', 'ment', 'ent', 'ism', 'ate',
                'iti', 'ous', 'ive', 'ize', 'ion',
            ]),
        ];
    }
}
