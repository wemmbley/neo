<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

use Modules\Admin\UI;

/** Контейнер для полей: Panel и Tab. Сам значений не хранит. */
abstract class Group
{
    /** @param list<Field|Group> $children */
    final public function __construct(public string $title, protected array $children = [])
    {
        $this->title = UI::text($title);
    }

    /** @param list<Field|Group> $children */
    public static function make(string $title, array $children = []): static
    {
        return new static($title, $children);
    }

    /** Копия группы с другими потомками: значок вкладки и прочие свойства сохраняются (в отличие от ::make()). @param list<Field|Group> $children */
    public function withChildren(array $children): static
    {
        $copy = clone $this;
        $copy->children = $children;

        return $copy;
    }

    /** @return list<Field|Group> */
    public function children(): array
    {
        return $this->children;
    }
}
