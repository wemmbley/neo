<?php

declare(strict_types=1);

namespace Neo\Information\Search\Synonyms;

use Closure;
use Neo\Information\Cache\Contracts\CacheStoreContract;
use Neo\Information\Search\Analysis\StemmerRegistry;
use Neo\Information\Search\Contracts\SynonymSourceContract;

/**
 * Источники синонимов и их скомпилированная карта.
 *
 * Компиляция гоняет все слова через анализатор, поэтому её результат кэшируется на двух уровнях:
 * в памяти процесса и в кэше Neo. Ключ зависит от версий источников и от набора стеммеров, так что правка
 * словаря или смена стеммера подхватывается сама, без ручного сброса.
 */
final class SynonymRegistry
{
    private const int CACHE_TTL = 86400;

    /** @var list<SynonymSourceContract> */
    private array $sources = [];

    private ?SynonymMap $map = null;

    private ?string $mapKey = null;

    /**
     * @param Closure(): ?CacheStoreContract $cache ленивая выдача хранилища кэша (null: без кэша)
     */
    public function __construct(
        private readonly SynonymCompiler $compiler,
        private readonly StemmerRegistry $stemmers,
        private readonly Closure $cache,
    ) {}

    public function add(SynonymSourceContract $source): static
    {
        $this->sources[] = $source;
        $this->map = null;
        $this->mapKey = null;

        return $this;
    }

    public function map(): SynonymMap
    {
        if ($this->sources === []) {
            return $this->map ??= new SynonymMap();
        }

        $versions = array_map(static fn (SynonymSourceContract $s): string => $s->version(), $this->sources);
        $key = md5(implode('|', $versions) . '|' . $this->stemmers->signature());

        if ($this->map !== null && $this->mapKey === $key) {
            return $this->map;
        }

        $store = ($this->cache)();
        $cacheKey = 'search.synonyms.' . $key;
        $cached = $store?->get($cacheKey);

        if (is_array($cached)) {
            $map = SynonymMap::fromArray($cached);
        } else {
            $map = $this->compiler->compile($this->sources);
            $store?->put($cacheKey, $map->toArray(), self::CACHE_TTL);
        }

        $this->mapKey = $key;

        return $this->map = $map;
    }
}
