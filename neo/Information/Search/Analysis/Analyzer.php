<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis;

/**
 * Конвейер анализа текста: токенайзер → стоп-слова → стеммер языка.
 *
 * ГЛАВНОЕ ПРАВИЛО: и документы при индексации, и запросы при поиске проходят через один и тот же
 * анализатор. Тогда «машинами» в документе и «машина» в запросе приводятся к одной основе и находят друг друга.
 *
 * Термины индекса хранятся с префиксом языка («ru:машин»): так одинаково выглядящие основы разных
 * языков не смешиваются, а язык поиска задаётся просто набором префиксов.
 */
final class Analyzer
{
    public function __construct(
        private readonly StemmerRegistry $stemmers,
        private readonly Tokenizer $tokenizer = new Tokenizer(),
        private readonly StopWords $stopWords = new StopWords(),
        private readonly bool $useStopWords = true,
    ) {}

    public function stemmers(): StemmerRegistry
    {
        return $this->stemmers;
    }

    /**
     * Ключ термина в индексе: «ru:машин».
     */
    public static function termKey(string $language, string $stem): string
    {
        return $language . ':' . $stem;
    }

    /**
     * Основы слов текста (с повторами, в порядке следования).
     *
     * Если весь текст состоит из стоп-слов («что это»), они не отбрасываются: иначе запрос ничего бы не нашёл.
     *
     * @return list<string>
     */
    public function analyze(string $text, string $language): array
    {
        $language = $this->stemmers->normalize($language);
        $tokens = $this->tokenizer->tokenize($text);

        if ($this->useStopWords) {
            $kept = array_values(array_filter(
                $tokens,
                fn (string $token): bool => !$this->stopWords->isStopWord($language, $token),
            ));

            $tokens = $kept === [] ? $tokens : $kept;
        }

        $stems = [];

        foreach ($tokens as $token) {
            $stems[] = $this->stemmers->stem($language, $token);
        }

        return $stems;
    }

    /**
     * Частоты основ и длина текста в словах (нужна для нормализации BM25).
     *
     * @return array{0: array<string, int>, 1: int}
     */
    public function frequencies(string $text, string $language): array
    {
        $stems = $this->analyze($text, $language);
        $counts = [];

        foreach ($stems as $stem) {
            $counts[$stem] = ($counts[$stem] ?? 0) + 1;
        }

        return [$counts, count($stems)];
    }

    /**
     * Разбор поискового запроса сразу для нескольких языков.
     *
     * Для каждого слова запроса возвращается список терминов («ru:машин», «uk:машин»): слово ищется
     * в каждом из языков. Слово пропускается как стоп-слово, только если оно стоп-слово во всех языках;
     * если пропущены все слова, остаются все.
     *
     * @param list<string> $languages нормализованные коды языков
     * @return list<list<string>>
     */
    public function queryTerms(string $text, array $languages): array
    {
        $tokens = $this->tokenizer->tokenize($text);

        if ($this->useStopWords) {
            $kept = array_values(array_filter($tokens, function (string $token) use ($languages): bool {
                foreach ($languages as $language) {
                    if (!$this->stopWords->isStopWord($language, $token)) {
                        return true;
                    }
                }

                return false;
            }));

            $tokens = $kept === [] ? $tokens : $kept;
        }

        $result = [];

        foreach ($tokens as $token) {
            $terms = [];

            foreach ($languages as $language) {
                $terms[] = self::termKey($language, $this->stemmers->stem($language, $token));
            }

            $result[] = array_values(array_unique($terms));
        }

        return $result;
    }
}
