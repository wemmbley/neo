<?php

declare(strict_types=1);

namespace Neo\Network\Docs;

/**
 * Готовая к показу страница документации.
 */
final readonly class DocsPage
{
    /**
     * @param list<array{level: int, id: string, text: string}> $toc заголовки второго и третьего уровня
     * @param array<string, mixed>                              $meta front matter файла
     */
    public function __construct(
        public DocsNode $node,
        public string $title,
        public ?string $icon,
        public string $html,
        public array $toc,
        public array $meta,
        public bool $hasHeading,
    ) {}
}
