<?php

declare(strict_types=1);

namespace Neo\Information\Search\Analysis;

use Closure;
use Neo\Information\Search\Analysis\Stemmers\IdentityStemmer;
use Neo\Information\Search\Contracts\StemmerContract;
use Neo\Information\Search\Exceptions\SearchException;

/**
 * Реестр стеммеров по языкам. Сюда подключаются и встроенные стеммеры, и ваши:
 * ядро поиска знает только StemmerContract (принцип Open-Closed).
 *
 *     $registry->register(new GermanStemmer());                    // язык берётся из $stemmer->language()
 *     $registry->register(fn () => new GermanStemmer(), 'de');     // ленивая регистрация
 *     $registry->alias('ua', 'uk');                                 // локаль «ua» ведёт на язык «uk»
 *
 * Повторная регистрация языка заменяет стеммер, так что любой встроенный можно подменить.
 *
 * Кэш основ: слово → основа запоминается в памяти процесса (в Swoole живёт всё время жизни воркера).
 * Стемминг дешёвый, но тексты сильно повторяются, и поиск по памяти в разы быстрее. Размер ограничен:
 * при переполнении кэш просто очищается. Кэш общей памятью или файлом тут не нужен: чтение из них медленнее,
 * чем сам стемминг.
 */
final class StemmerRegistry
{
    /** @var array<string, StemmerContract|Closure> */
    private array $stemmers = [];

    /** @var array<string, string> */
    private array $aliases = [];

    /** @var array<string, array<string, string>> язык → слово → основа */
    private array $memo = [];

    private int $memoSize = 0;

    private ?string $signature = null;

    public function __construct(private readonly int $memoLimit = 100_000) {}

    /**
     * @param StemmerContract|Closure(): StemmerContract $stemmer
     */
    public function register(StemmerContract|Closure $stemmer, ?string $language = null): static
    {
        $language = $stemmer instanceof StemmerContract ? ($language ?? $stemmer->language()) : $language;

        if ($language === null || $language === '') {
            throw new SearchException('Для ленивого стеммера нужно указать язык: register(fn () => ..., \'de\').');
        }

        $language = $this->normalize($language);

        $this->stemmers[$language] = $stemmer;
        $this->reset();

        return $this;
    }

    public function alias(string $alias, string $language): static
    {
        $this->aliases[strtolower($alias)] = strtolower($language);
        $this->reset();

        return $this;
    }

    /**
     * Приводит локаль к коду языка: «RU», «ru_RU», «ru-RU» → «ru»; «ua» → «uk» (через alias()).
     */
    public function normalize(string $language): string
    {
        $language = strtolower($language);
        $cut = strcspn($language, '-_');

        if ($cut < strlen($language)) {
            $language = substr($language, 0, $cut);
        }

        return $this->aliases[$language] ?? $language;
    }

    public function has(string $language): bool
    {
        return isset($this->stemmers[$this->normalize($language)]);
    }

    /**
     * @return list<string>
     */
    public function languages(): array
    {
        return array_keys($this->stemmers);
    }

    /**
     * Стеммер языка. Если для языка стеммера нет, слова остаются как есть (поиск по точным формам).
     */
    public function for(string $language): StemmerContract
    {
        $language = $this->normalize($language);
        $stemmer = $this->stemmers[$language] ?? null;

        if ($stemmer instanceof Closure) {
            $stemmer = $stemmer();

            if (!$stemmer instanceof StemmerContract) {
                throw new SearchException("Фабрика стеммера [{$language}] должна вернуть " . StemmerContract::class . '.');
            }

            $this->stemmers[$language] = $stemmer;
        }

        return $stemmer ?? new IdentityStemmer($language);
    }

    /**
     * Основа слова (слово уже в нижнем регистре, язык уже нормализован).
     */
    public function stem(string $language, string $word): string
    {
        $cached = $this->memo[$language][$word] ?? null;

        if ($cached !== null) {
            return $cached;
        }

        if ($this->memoSize >= $this->memoLimit) {
            $this->memo = [];
            $this->memoSize = 0;
        }

        $this->memoSize++;

        return $this->memo[$language][$word] = $this->for($language)->stem($word);
    }

    /**
     * Отпечаток набора стеммеров: меняется, когда подключают или подменяют стеммер.
     * Входит в ключи кэша, чтобы закэшированные результаты не пережили смену стеммеров.
     */
    public function signature(): string
    {
        if ($this->signature !== null) {
            return $this->signature;
        }

        $parts = [];

        foreach (array_keys($this->stemmers) as $language) {
            $parts[] = $language . '=' . $this->for($language)::class;
        }

        sort($parts);

        return $this->signature = md5(implode(',', $parts) . '|' . implode(',', array_map(
            static fn (string $a, string $b): string => $a . '>' . $b,
            array_keys($this->aliases),
            $this->aliases,
        )));
    }

    /**
     * Сбрасывает всё, что зависит от набора стеммеров и псевдонимов.
     */
    private function reset(): void
    {
        $this->memo = [];
        $this->memoSize = 0;
        $this->signature = null;
    }
}
