<?php

declare(strict_types=1);

namespace Neo\Information\Search\Synonyms;

use Neo\Information\Search\Analysis\Analyzer;
use Neo\Information\Search\Contracts\SynonymSourceContract;

/**
 * Превращает группы слов в карту эквивалентных терминов индекса.
 *
 * Каждое слово группы проходит тот же анализатор, что и тексты. Поэтому формы, которые стеммер сводит к одной
 * основе («толстовка» и «толстовками»), перечислять не нужно. Формы с разными основами («автомобиль» и
 * «автомобили» у Snowball Russian) нужно записать обе.
 */
final class SynonymCompiler
{
    public function __construct(private readonly Analyzer $analyzer) {}

    /**
     * @param list<SynonymSourceContract> $sources
     */
    public function compile(array $sources): SynonymMap
    {
        $map = [];
        $skipped = [];

        foreach ($sources as $source) {
            foreach ($source->groups() as $groupLanguage => $groups) {
                foreach ($groups as $group) {
                    $terms = [];

                    foreach ($group as $entry) {
                        $term = $this->term((string) $entry, (string) $groupLanguage);

                        if ($term === null) {
                            $skipped[] = (string) $entry;

                            continue;
                        }

                        $terms[$term] = true;
                    }

                    $terms = array_keys($terms);

                    if (count($terms) < 2) {
                        continue;
                    }

                    foreach ($terms as $term) {
                        $map[$term] = array_values(array_unique([
                            ...($map[$term] ?? []),
                            ...array_values(array_diff($terms, [$term])),
                        ]));
                    }
                }
            }
        }

        return new SynonymMap($map, array_values(array_unique($skipped)));
    }

    /**
     * Термин индекса для записи словаря или null, если запись непригодна.
     */
    private function term(string $entry, string $groupLanguage): ?string
    {
        $registry = $this->analyzer->stemmers();
        $language = $groupLanguage;

        if (preg_match('/^([A-Za-z]{2,8}):(.+)$/u', $entry, $m) === 1) {
            $language = $m[1];
            $entry = $m[2];
        }

        if ($language === '*' || $language === '') {
            return null;
        }

        $language = $registry->normalize($language);
        $stems = $this->analyzer->analyze($entry, $language);

        return count($stems) === 1 ? Analyzer::termKey($language, $stems[0]) : null;
    }
}
