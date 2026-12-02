<?php

declare(strict_types=1);

namespace Modules\Admin\Menu;

/** Готовая SVG-иконка для меню: `->icon(svg('<svg ...>'))`. */
final class Svg
{
    public function __construct(public readonly string $markup) {}

    public static function make(string $markup): self
    {
        return new self($markup);
    }
}
