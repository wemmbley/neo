<?php

declare(strict_types=1);

namespace Neo\Information\Search\Synonyms;

use Neo\Information\Search\Contracts\SynonymSourceContract;

/**
 * Синонимы из массива (app/Config/Search.php, ключ `synonyms`).
 */
final class ArraySynonymSource implements SynonymSourceContract
{
    private readonly string $version;

    /**
     * @param array<string, list<list<string>>> $groups
     */
    public function __construct(private readonly array $groups)
    {
        $this->version = md5(serialize($groups));
    }

    public function groups(): array
    {
        return $this->groups;
    }

    public function version(): string
    {
        return $this->version;
    }
}
