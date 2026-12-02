<?php

declare(strict_types=1);

namespace Modules\Admin\Menu;

/**
 * Выпадающий список пунктов. Внутри может быть другой список (глубина не ограничена).
 *
 *     MenuList::make('Доступ', fn () => [
 *         MenuItem::make('Роли', RoleResource::class),
 *     ])->icon('lock')->badgeNotificate();
 */
final class MenuList extends MenuNode
{
    /** @var list<MenuNode> */
    private array $nodes;

    public ?bool $notificate = null;

    /** @param callable|array<int, MenuNode> $children */
    private function __construct(callable|array $children)
    {
        $this->nodes = self::children($children);
    }

    /** @param callable|array<int, MenuNode> $children */
    public static function make(string $label, callable|array $children): self
    {
        $list = new self($children);
        $list->label = $label;

        return $list;
    }

    /** Синий маячок у закрытого списка, если у пунктов внутри есть бейджи. По умолчанию — admin.menu.dot.enabled. */
    public function badgeNotificate(bool $on = true): self
    {
        $this->notificate = $on;

        return $this;
    }

    /** @return list<MenuNode> */
    public function nodes(): array
    {
        return $this->nodes;
    }
}
