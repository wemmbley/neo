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

    /** Ключ слота: списки с одним ключом из разных отсеков и модулей сливаются в один выпадающий список. */
    public ?string $slot = null;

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

    /**
     * Общий выпадающий список. Если несколько модулей объявили список с одним ключом (например `system`), в меню он
     * один: пункты складываются, порядок внутри задаёт position() каждого пункта. Подпись и иконку берёт первый.
     */
    public function slot(string $key): self
    {
        $this->slot = $key;

        return $this;
    }

    /** @return list<MenuNode> */
    public function nodes(): array
    {
        return $this->nodes;
    }
}
