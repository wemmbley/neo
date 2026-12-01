<?php

declare(strict_types=1);

namespace Neo\Information\Search\Synonyms;

/**
 * Скомпилированные синонимы: термин индекса («ru:машин») → термины-эквиваленты
 * («ru:автомобил», «ru:авт»). Состоит из одних массивов, поэтому спокойно лежит в кэше.
 *
 * Синонимы подставляются при поиске, а не при индексации: словарь можно менять без переиндексации.
 */
final readonly class SynonymMap
{
    /** Отпечаток содержимого: входит в ключи кэша результатов. */
    public string $fingerprint;

    /**
     * @param array<string, list<string>> $map
     * @param list<string> $skipped записи, которые не удалось использовать (для отладки)
     */
    public function __construct(
        private array $map = [],
        private array $skipped = [],
    ) {
        $this->fingerprint = md5(serialize($map));
    }

    /**
     * @return list<string>
     */
    public function variants(string $term): array
    {
        return $this->map[$term] ?? [];
    }

    public function isEmpty(): bool
    {
        return $this->map === [];
    }

    /**
     * Записи, пропущенные при компиляции (многословные или без языка).
     *
     * @return list<string>
     */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /**
     * @return array{map: array<string, list<string>>, skipped: list<string>}
     */
    public function toArray(): array
    {
        return ['map' => $this->map, 'skipped' => $this->skipped];
    }

    /**
     * @param array{map?: array<string, list<string>>, skipped?: list<string>} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['map'] ?? [], $data['skipped'] ?? []);
    }
}
