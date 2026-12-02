<?php

declare(strict_types=1);

namespace Modules\Admin\Menu;

/**
 * Отсек меню: заголовок, отступ и пункты/списки внутри.
 *
 *     MenuSection::make('Безопасность', fn () => [
 *         MenuList::make('Пользователи', fn () => [MenuItem::make('Роли', RoleResource::class)]),
 *         MenuItem::make('Пользователи', UserResource::class)->icon('users'),
 *     ]);
 */
final class MenuSection
{
    /** @var list<MenuNode> */
    private array $nodes;

    /** @param callable|array<int, MenuNode> $children */
    private function __construct(public readonly ?string $label, callable|array $children)
    {
        $list = is_callable($children) ? $children() : $children;
        $this->nodes = array_values(array_filter((array) $list, static fn (mixed $node): bool => $node instanceof MenuNode));
    }

    /** @param callable|array<int, MenuNode> $children */
    public static function make(?string $label, callable|array $children): self
    {
        return new self($label, $children);
    }

    /** @return list<MenuNode> */
    public function nodes(): array
    {
        return $this->nodes;
    }
}
