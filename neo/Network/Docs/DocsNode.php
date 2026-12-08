<?php

declare(strict_types=1);

namespace Neo\Network\Docs;

/**
 * Узел меню документации: папка (выпадающий список) или страница (markdown-файл).
 */
final class DocsNode
{
    /** @var list<DocsNode> */
    public array $children = [];

    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly string $title,
        public readonly ?string $icon,
        public readonly string $slug,
        public readonly string $path,
        public readonly string $file,
        public readonly int $depth,
    ) {}

    public function isFolder(): bool
    {
        return $this->type === 'folder';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'name' => $this->name,
            'title' => $this->title,
            'icon' => $this->icon,
            'slug' => $this->slug,
            'path' => $this->path,
            'file' => $this->file,
            'depth' => $this->depth,
            'children' => array_map(static fn (self $child): array => $child->toArray(), $this->children),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $node = new self(
            (string) $data['type'],
            (string) $data['name'],
            (string) $data['title'],
            $data['icon'] !== null ? (string) $data['icon'] : null,
            (string) $data['slug'],
            (string) $data['path'],
            (string) $data['file'],
            (int) $data['depth'],
        );

        $node->children = array_map(self::fromArray(...), (array) ($data['children'] ?? []));

        return $node;
    }
}
