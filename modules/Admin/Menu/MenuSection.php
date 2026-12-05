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

    /** Место отсека в меню: меньше — выше. Отсеки с одинаковым значением идут в порядке объявления. */
    public int $order = 50;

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

    /**
     * Позиция отсека в меню (по умолчанию 50). Ориентиры: контент 10, пользователи 20, маркетинг 30, очереди 40,
     * мониторинг 60, ресурсы вне описания меню 90, настройки 100 (всегда в самом конце).
     */
    public function order(int $order): self
    {
        $this->order = $order;

        return $this;
    }

    /** @return list<MenuNode> */
    public function nodes(): array
    {
        return $this->nodes;
    }
}
