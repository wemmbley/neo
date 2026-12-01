<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis\Stemmers;

/**
 * Украинский стеммер.
 *
 * Для украинского нет алгоритма Snowball, поэтому правила здесь свои. Схема та же, что у русского:
 * отрезается самое длинное подходящее окончание, шаги идут в порядке
 * «возвратный суффикс → прилагательное (с причастным суффиксом) → глагол → существительное →
 * словообразовательное «-ість» → доводка основы».
 *
 * Отличия от русского Snowball:
 *  - вместо области RV работает минимальная длина основы (2 буквы): в украинском много корней
 *    без гласных («вч-ити», «др-ати»), и RV на них ничего бы не отрезал;
 *  - короткие глагольные окончания («-ла», «-ло», «-ли», «-й») отрезаются только после тематической
 *    гласной, иначе «стола» превращалось бы в «ст»;
 *  - доводка основы: мягкий знак, удвоенная согласная, тематическая гласная, суффикс «-ува-»/«-юва-»
 *    и чередование о/і в закрытом слоге (стіл/стола, ніч/ночі, кінь/коня).
 *
 * Апострофы выбрасываются («п'ять» → «пять»), «ґ» приводится к «г».
 *
 * Качество проверено на полных парадигмах словаря pymorphy3 (uk): в основную основу лексемы
 * попадает около 91% форм существительных, 97% прилагательных и 93% глаголов.
 * Чередования согласных (рука/руці, водити/воджу) не обрабатываются.
 */
final class UkrainianStemmer extends SuffixStemmer
{
    /** Минимальная длина основы в байтах (2 буквы). */
    private const int MIN = 4;

    private const string CONSONANTS = 'бвгджзйклмнпрстфхцчшщ';

    /** Гласные, после которых «-ла», «-ло», «-ли», «-й» считаются глагольными окончаниями. */
    private const array THEMATIC = ['а', 'я', 'и', 'і', 'у', 'ю', 'є', 'е'];

    /** @var array<string, list<string>>|null */
    private static ?array $lists = null;

    public function language(): string
    {
        return 'uk';
    }

    public function stem(string $word): string
    {
        $word = str_replace(["'", '’', 'ʼ', '`', '´', 'ґ'], ['', '', '', '', '', 'г'], $word);

        if (strlen($word) <= self::MIN) {
            return $word;
        }

        $lists = self::lists();

        $word = $this->remove($word, $lists['reflexive']) ?? $word;

        $result = $this->adjectival($word, $lists)
            ?? $this->verb($word, $lists)
            ?? $this->remove($word, $lists['noun']);

        $word = $result ?? $word;
        $word = $this->remove($word, $lists['derivational']) ?? $word;

        return $this->tidyUp($word);
    }

    private function adjectival(string $word, array $lists): ?string
    {
        $stem = $this->remove($word, $lists['adjective']);

        if ($stem === null) {
            return null;
        }

        return $this->remove($stem, $lists['participle']) ?? $stem;
    }

    /**
     * Глагол: обычные окончания и «короткие», которые глагольные только после тематической гласной.
     */
    private function verb(string $word, array $lists): ?string
    {
        $ending = self::longest($word, $lists['verb'], self::MIN);

        if ($ending === null) {
            return null;
        }

        if (in_array($ending, $lists['verbShort'], true)
            && !in_array(substr($word, -strlen($ending) - 2, 2), self::THEMATIC, true)
        ) {
            return null;
        }

        return self::chop($word, strlen($ending));
    }

    /**
     * @param list<string> $endings
     */
    private function remove(string $word, array $endings): ?string
    {
        $ending = self::longest($word, $endings, self::MIN);

        return $ending === null ? null : self::chop($word, strlen($ending));
    }

    private function tidyUp(string $word): string
    {
        $room = static fn (string $w, int $bytes): bool => strlen($w) - $bytes >= self::MIN;

        # Мягкий знак в конце.
        if ($room($word, 2) && str_ends_with($word, 'ь')) {
            $word = self::chop($word, 2);
        }

        # Удвоенная согласная в конце: нічч-ю → ніч.
        if ($room($word, 2) && preg_match('/([' . self::CONSONANTS . '])\1$/u', $word) === 1) {
            $word = self::chop($word, 2);
        }

        # Тематическая гласная: вчи-ти / вч-у / вч-ать → вч.
        if ($room($word, 2) && preg_match('/[аеєиіїоуюя]$/u', $word) === 1) {
            $word = self::chop($word, 2);
        }

        # Суффикс -ува-/-юва-: купув-ати → куп, працюв-ати → прац.
        if ($room($word, 4) && (str_ends_with($word, 'ув') || str_ends_with($word, 'юв'))) {
            $word = self::chop($word, 4);
        }

        # Чередование о/і в закрытом слоге: стіл → стол, ніч → ноч, кінь → кон.
        return preg_replace('/і([' . self::CONSONANTS . '])$/u', 'о$1', $word) ?? $word;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function lists(): array
    {
        if (self::$lists !== null) {
            return self::$lists;
        }

        $verbShort = ['ла', 'ло', 'ли', 'й'];

        $verb = [
            'ти', 'ть', 'ю', 'єш', 'ємо', 'єте', 'є', 'ють', 'ять', 'иш', 'имо', 'ите', 'ить', 'ать', 'ав', 'ала',
            'ало', 'али', 'ив', 'ила', 'ило', 'или', 'ув', 'ула', 'уло', 'ули', 'емо', 'ете', 'еш', 'ем', 'ут', 'уть',
            'ймо', 'йте', 'ім', 'їм', 'ає', 'аєш', 'аємо', 'аєте', 'ають', 'аю', 'ую', 'уєш', 'уєте', 'уємо', 'ує',
            'ують', 'иму', 'имеш', 'име', 'имемо', 'имете', 'имуть', 'тиму', 'тимеш', 'тиме', 'тимемо', 'тимете',
            'тимуть', 'тимем', 'ьмо', 'ьте', 'імо', 'іть', 'іте', 'яв', 'яла', 'яло', 'яли', 'ів', 'іла', 'іло',
            'іли', 'ює', 'юєш', 'юємо', 'юєте', 'юють',
        ];

        return self::$lists = [
            'reflexive' => ['ся', 'сь'],
            'adjective' => self::sorted([
                'ий', 'ій', 'ого', 'ього', 'ому', 'ьому', 'им', 'ім', 'ою', 'ею', 'єю', 'ої', 'ьої', 'ьою',
                'их', 'іх', 'ими', 'іми',
            ]),
            'participle' => self::sorted(['уч', 'юч', 'ач', 'яч', 'ен', 'єн', 'ан', 'ян', 'ут']),
            'verbShort' => $verbShort,
            'verb' => self::sorted([...$verb, ...$verbShort]),
            'noun' => self::sorted([
                'а', 'я', 'е', 'є', 'и', 'і', 'ї', 'у', 'ю', 'о', 'ом', 'ем', 'єм', 'ою', 'ею', 'єю', 'ам', 'ям', 'ах',
                'ях', 'ами', 'ями', 'ми', 'ьми', 'ів', 'їв', 'ей', 'ь', 'ові', 'еві', 'єві',
            ]),
            'derivational' => ['ість', 'ост'],
        ];
    }
}
