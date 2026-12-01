<?php

declare(strict_types=1);

namespace Neo\Information\Search\Index;

use Neo\Information\Search\Exceptions\SearchException;

/**
 * Настройки одного индекса из app/Config/Search.php.
 *
 *     'posts' => [
 *         'fields' => ['title' => 5, 'tags' => 3, 'content' => 1],   // веса полей
 *         'k1'     => 1.2,    // насыщение частоты слова (необязательно)
 *         'b'      => 0.75,   // влияние длины поля (необязательно)
 *         'source' => App\Models\Post::class,   // что переиндексирует `search:reindex` (необязательно)
 *     ]
 */
final readonly class IndexSettings
{
    /**
     * @param array<string, float> $fields поле → вес
     */
    public function __construct(
        public string $name,
        public array $fields,
        public float $k1 = 1.2,
        public float $b = 0.75,
        public ?string $source = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(string $name, array $config): self
    {
        $fields = $config['fields'] ?? null;

        if (!is_array($fields) || $fields === []) {
            throw new SearchException("У индекса [{$name}] не заданы поля: укажите `fields` => ['title' => 5, 'content' => 1].");
        }

        $weights = [];

        foreach ($fields as $field => $weight) {
            if (is_int($field)) {
                $field = (string) $weight;
                $weight = 1;
            }

            if (preg_match('/^[A-Za-z0-9_.-]{1,48}$/', $field) !== 1) {
                throw new SearchException("Недопустимое имя поля [{$field}] в индексе [{$name}]: до 48 символов из A-Z a-z 0-9 _ . -");
            }

            if (!is_int($weight) && !is_float($weight) || $weight < 0) {
                throw new SearchException("Вес поля [{$field}] в индексе [{$name}] должен быть числом не меньше 0.");
            }

            $weights[$field] = (float) $weight;
        }

        return new self(
            $name,
            $weights,
            (float) ($config['k1'] ?? 1.2),
            (float) ($config['b'] ?? 0.75),
            $config['source'] ?? null,
        );
    }
}
