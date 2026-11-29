<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Widgets;

use Closure;
use Neo\Presentation\Admin\Admin;

/**
 * Универсальный контейнер: любой тег, классы, атрибуты и вложенные Node/Widget.
 *
 *     Node::make('div', function () {
 *         TotalUsersWidget::make()->class('col-span-2');
 *     })->class('grid grid-cols-3 gap-4');
 */
final class Node implements Renderable
{
    /** @var list<string> */
    private array $classes = [];
    /** @var array<string, string|true> */
    private array $attributes = [];
    /** @var list<Renderable> */
    private array $children = [];
    private ?string $text = null;

    private function __construct(private readonly string $tag) {}

    public static function make(string $tag = 'div', ?Closure $children = null): self
    {
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $tag)) {
            throw new \InvalidArgumentException("Недопустимый тег «{$tag}».");
        }

        $node = new self($tag);
        Collector::add($node);

        if ($children !== null) {
            Collector::enter();

            try {
                $returned = $children();
            } finally {
                $inner = Collector::leave();
            }

            $node->children = $inner !== [] ? $inner : Collector::normalize($returned);
        }

        return $node;
    }

    public function class(string $classes): self
    {
        $this->classes[] = $classes;

        return $this;
    }

    public function id(string $id): self
    {
        return $this->attribute('id', $id);
    }

    public function attribute(string $name, string|true $value = true): self
    {
        if (!preg_match('/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/', $name) || stripos($name, 'on') === 0) {
            throw new \InvalidArgumentException("Недопустимый атрибут «{$name}».");
        }

        $this->attributes[$name] = $value;

        return $this;
    }

    /** Текстовое содержимое (экранируется). */
    public function text(string $text): self
    {
        $this->text = $text;

        return $this;
    }

    public function render(Admin $admin): string
    {
        $attributes = $this->attributes;
        $this->classes !== [] && $attributes['class'] = implode(' ', $this->classes);

        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= $value === true ? ' ' . $name : ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        $inner = $this->text !== null ? htmlspecialchars($this->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
        foreach ($this->children as $child) {
            $inner .= $child->render($admin);
        }

        return '<' . $this->tag . $html . '>' . $inner . '</' . $this->tag . '>';
    }
}
