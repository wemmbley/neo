<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis\Stemmers;

/**
 * Русский стеммер: собственный порт алгоритма Snowball Russian
 * (https://snowballstem.org/algorithms/russian/stemmer.html).
 *
 * Правила те же, что у Snowball: окончания ищутся только в области RV
 * (после первой гласной), суффиксы словообразования только в R2.
 * Берётся самое длинное подходящее окончание, и если его дополнительное условие
 * (перед ним «а»/«я») не выполнено, шаг не срабатывает: более короткое не пробуется.
 */
final class RussianStemmer extends SuffixStemmer
{
    private const string VOWELS = 'аеиоуыэюя';

    /** @var array<string, list<string>>|null */
    private static ?array $endings = null;

    public function language(): string
    {
        return 'ru';
    }

    public function stem(string $word): string
    {
        $word = str_replace('ё', 'е', $word);

        [$rv, $r2] = $this->regions($word);

        if ($rv >= strlen($word)) {
            return $word;
        }

        $e = self::endings();

        # Шаг 1. Деепричастие, иначе: возвратный суффикс + прилагательное, глагол или существительное.
        $result = $this->perfectiveGerund($word, $rv, $e);

        if ($result === null) {
            $word = $this->reflexive($word, $rv, $e);

            $result = $this->adjectival($word, $rv, $e)
                ?? $this->verb($word, $rv, $e)
                ?? $this->noun($word, $rv, $e);
        }

        $word = $result ?? $word;

        # Шаг 2. Конечная «и».
        if (self::longest($word, ['и'], $rv) !== null) {
            $word = self::chop($word, 2);
        }

        # Шаг 3. Словообразующее «ость»/«ост» в R2.
        $ending = self::longest($word, $e['derivational'], $r2);

        if ($ending !== null) {
            $word = self::chop($word, strlen($ending));
        }

        # Шаг 4. Превосходная степень, удвоенная «н», мягкий знак.
        return $this->tidyUp($word, $rv, $e);
    }

    /**
     * Границы областей в байтах: RV (после первой гласной) и R2.
     *
     * @return array{0: int, 1: int}
     */
    private function regions(string $word): array
    {
        $length = strlen($word);
        $vowels = self::VOWELS;

        if (preg_match("/[{$vowels}]/u", $word, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [$length, $length];
        }

        $rv = $m[0][1] + strlen($m[0][0]);

        # R1: после первой негласной, идущей за гласной.
        if (preg_match("/[^{$vowels}]/u", substr($word, $rv), $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [$rv, $length];
        }

        $r1 = $rv + $m[0][1] + strlen($m[0][0]);

        # R2: то же самое внутри R1.
        if (preg_match("/[{$vowels}]+[^{$vowels}]/u", substr($word, $r1), $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [$rv, $length];
        }

        return [$rv, $r1 + $m[0][1] + strlen($m[0][0])];
    }

    /**
     * Перед окончанием стоит «а» или «я» (и эта буква лежит в RV).
     */
    private function afterAYa(string $word, string $ending, int $rv): bool
    {
        $start = strlen($word) - strlen($ending) - 2;

        return $start >= $rv && in_array(substr($word, $start, 2), ['а', 'я'], true);
    }

    private function perfectiveGerund(string $word, int $rv, array $e): ?string
    {
        $ending = self::longest($word, $e['gerund'], $rv);

        if ($ending === null) {
            return null;
        }

        if (in_array($ending, $e['gerund1'], true) && !$this->afterAYa($word, $ending, $rv)) {
            return null;
        }

        return self::chop($word, strlen($ending));
    }

    private function reflexive(string $word, int $rv, array $e): string
    {
        $ending = self::longest($word, $e['reflexive'], $rv);

        return $ending === null ? $word : self::chop($word, strlen($ending));
    }

    private function adjectival(string $word, int $rv, array $e): ?string
    {
        $ending = self::longest($word, $e['adjective'], $rv);

        if ($ending === null) {
            return null;
        }

        $word = self::chop($word, strlen($ending));

        $participle = self::longest($word, $e['participle'], $rv);

        if ($participle === null) {
            return $word;
        }

        if (in_array($participle, $e['participle1'], true) && !$this->afterAYa($word, $participle, $rv)) {
            return $word;
        }

        return self::chop($word, strlen($participle));
    }

    private function verb(string $word, int $rv, array $e): ?string
    {
        $ending = self::longest($word, $e['verb'], $rv);

        if ($ending === null) {
            return null;
        }

        if (in_array($ending, $e['verb1'], true) && !$this->afterAYa($word, $ending, $rv)) {
            return null;
        }

        return self::chop($word, strlen($ending));
    }

    private function noun(string $word, int $rv, array $e): ?string
    {
        $ending = self::longest($word, $e['noun'], $rv);

        return $ending === null ? null : self::chop($word, strlen($ending));
    }

    private function tidyUp(string $word, int $rv, array $e): string
    {
        $ending = self::longest($word, ['ейше', 'ейш', 'нн', 'ь'], $rv);

        if ($ending === null) {
            return $word;
        }

        # «нн» → «н», «ь» → пусто: в обоих случаях уходит одна буква (2 байта).
        if ($ending === 'нн' || $ending === 'ь') {
            return self::chop($word, 2);
        }

        $word = self::chop($word, strlen($ending));

        return self::longest($word, ['нн'], $rv) !== null ? self::chop($word, 2) : $word;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function endings(): array
    {
        if (self::$endings !== null) {
            return self::$endings;
        }

        $gerund1 = ['в', 'вши', 'вшись'];
        $gerund2 = ['ив', 'ивши', 'ившись', 'ыв', 'ывши', 'ывшись'];

        $participle1 = ['ем', 'нн', 'вш', 'ющ', 'щ'];
        $participle2 = ['ивш', 'ывш', 'ующ'];

        $verb1 = ['ла', 'на', 'ете', 'йте', 'ли', 'й', 'л', 'ем', 'н', 'ло', 'но', 'ет', 'ют', 'ны', 'ть', 'ешь', 'нно'];
        $verb2 = [
            'ила', 'ыла', 'ена', 'ейте', 'уйте', 'ите', 'или', 'ыли', 'ей', 'уй', 'ил', 'ыл', 'им', 'ым', 'ен',
            'ило', 'ыло', 'ено', 'ят', 'ует', 'уют', 'ит', 'ыт', 'ены', 'ить', 'ыть', 'ишь', 'ую', 'ю',
        ];

        return self::$endings = [
            'gerund' => self::sorted([...$gerund1, ...$gerund2]),
            'gerund1' => $gerund1,
            'reflexive' => ['ся', 'сь'],
            'adjective' => self::sorted([
                'ее', 'ие', 'ые', 'ое', 'ими', 'ыми', 'ей', 'ий', 'ый', 'ой', 'ем', 'им', 'ым', 'ом',
                'его', 'ого', 'ему', 'ому', 'их', 'ых', 'ую', 'юю', 'ая', 'яя', 'ою', 'ею',
            ]),
            'participle' => self::sorted([...$participle1, ...$participle2]),
            'participle1' => $participle1,
            'verb' => self::sorted([...$verb1, ...$verb2]),
            'verb1' => $verb1,
            'noun' => self::sorted([
                'а', 'ев', 'ов', 'ие', 'ье', 'е', 'иями', 'ями', 'ами', 'еи', 'ии', 'и', 'ией', 'ей', 'ой', 'ий', 'й',
                'иям', 'ям', 'ием', 'ем', 'ам', 'ом', 'о', 'у', 'ах', 'иях', 'ях', 'ы', 'ь', 'ию', 'ью', 'ю', 'ия', 'ья', 'я',
            ]),
            'derivational' => ['ость', 'ост'],
        ];
    }
}
