<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis;

/**
 * Стоп-слова: частые служебные слова («и», «the», «що»), которые почти не помогают отличить документы.
 *
 * Списки короткие и намеренно консервативные. Свои слова и языки добавляются через конструктор
 * (или `stop_words` в app/Config/Search.php): переданный список ЗАМЕНЯЕТ встроенный для этого языка.
 */
final class StopWords
{
    private const array DEFAULTS = [
        'en' => [
            'a', 'an', 'and', 'are', 'as', 'at', 'be', 'but', 'by', 'for', 'if', 'in', 'into', 'is', 'it', 'no', 'not',
            'of', 'on', 'or', 'such', 'that', 'the', 'their', 'then', 'there', 'these', 'they', 'this', 'to', 'was',
            'will', 'with',
        ],
        'ru' => [
            'и', 'в', 'во', 'не', 'что', 'он', 'на', 'я', 'с', 'со', 'как', 'а', 'то', 'все', 'она', 'так', 'его',
            'но', 'да', 'ты', 'к', 'у', 'же', 'вы', 'за', 'бы', 'по', 'только', 'ее', 'мне', 'было', 'вот', 'от',
            'меня', 'еще', 'о', 'из', 'ему', 'ли', 'если', 'или', 'ни', 'быть', 'был', 'до', 'для', 'мы', 'они',
            'это', 'этот', 'эта', 'эти', 'при', 'под', 'над', 'без', 'уже',
        ],
        'uk' => [
            'і', 'й', 'та', 'в', 'у', 'на', 'з', 'із', 'зі', 'що', 'це', 'як', 'але', 'не', 'до', 'від', 'по', 'за',
            'для', 'про', 'при', 'під', 'над', 'між', 'через', 'а', 'чи', 'ж', 'би', 'то', 'там', 'тут', 'я', 'ти',
            'він', 'вона', 'воно', 'ми', 'ви', 'вони', 'його', 'її', 'їх', 'цей', 'той', 'є', 'був', 'була', 'було',
            'були', 'бути', 'буде',
        ],
    ];

    /** @var array<string, array<string, true>> */
    private array $sets = [];

    /**
     * @param array<string, list<string>> $custom язык => слова (заменяют встроенный список языка)
     */
    public function __construct(array $custom = [])
    {
        foreach ([...self::DEFAULTS, ...$custom] as $language => $words) {
            $this->sets[$language] = array_fill_keys($words, true);
        }
    }

    public function isStopWord(string $language, string $token): bool
    {
        return isset($this->sets[$language][$token]);
    }
}
