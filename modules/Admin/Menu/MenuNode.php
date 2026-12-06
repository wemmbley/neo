<?php

declare(strict_types=1);

namespace Modules\Admin\Menu;

/**
 * Общая часть узлов меню: подпись и иконка.
 *
 * Иконка: `'users'` (Font Awesome, solid), `'fa-regular fa-user'` (класс целиком),
 * `svg('<svg>…')` (своя разметка) или `icon('cog', path: 'icons')` (файл public/Resources/icons/cog.svg).
 */
abstract class MenuNode
{
    public ?string $label = null;

    public string|Svg|null $icon = null;

    public ?string $iconPath = null;

    /** Место среди соседей внутри одного списка: меньше — выше; при равенстве порядок объявления. */
    public int $position = 50;

    public function position(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function icon(string|Svg $icon, ?string $path = null): static
    {
        $this->icon = $icon;
        $this->iconPath = $path;

        return $this;
    }

    /** HTML иконки (без цвета и размера: их задаёт шаблон). */
    public function iconHtml(string $default = 'fa-solid fa-circle'): string
    {
        $icon = $this->icon;

        if ($icon instanceof Svg) {
            return '<span class="inline-flex h-4 w-4 items-center justify-center [&>svg]:h-4 [&>svg]:w-4">' . $icon->markup . '</span>';
        }

        if ($icon === null || $icon === '') {
            return '<i class="' . htmlspecialchars($default, ENT_QUOTES) . '"></i>';
        }

        if ($this->iconPath !== null) {
            $src = resource(trim($this->iconPath, '/') . '/' . $icon . '.svg');

            return '<img src="' . htmlspecialchars($src, ENT_QUOTES) . '" alt="" class="h-4 w-4">';
        }

        $class = str_contains($icon, ' ') || str_starts_with($icon, 'fa-') ? $icon : 'fa-solid fa-' . $icon;

        return '<i class="' . htmlspecialchars($class, ENT_QUOTES) . '"></i>';
    }

    /**
     * @param callable|array<int, MenuNode> $children
     * @return list<MenuNode>
     */
    protected static function children(callable|array $children): array
    {
        $list = is_callable($children) ? $children() : $children;

        return array_values(array_filter((array) $list, static fn (mixed $node): bool => $node instanceof MenuNode));
    }
}
