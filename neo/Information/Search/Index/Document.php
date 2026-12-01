<?php

declare(strict_types=1);

namespace Neo\Information\Search\Index;

/**
 * Документ поискового индекса: ключ записи, язык её текста и поля с текстами.
 *
 * Перевод это отдельный документ с тем же ключом и другим языком: запись, у которой есть русский и
 * украинский тексты, индексируется двумя документами.
 *
 *     new Document('42', 'ru', ['title' => 'Худи оверсайз', 'tags' => ['одежда', 'зима'], 'content' => $html]);
 */
final readonly class Document
{
    /**
     * @param array<string, string|int|float|list<string|int|float>|null> $fields имя поля → текст (или список текстов)
     */
    public function __construct(
        public string $key,
        public string $language,
        public array $fields,
    ) {}

    /**
     * Текст поля одной строкой (списки склеиваются пробелом).
     */
    public function text(string $field): string
    {
        $value = $this->fields[$field] ?? null;

        if ($value === null) {
            return '';
        }

        return is_array($value) ? implode(' ', array_map('strval', $value)) : (string) $value;
    }
}
