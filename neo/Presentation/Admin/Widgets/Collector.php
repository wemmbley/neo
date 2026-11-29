<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Widgets;

use Closure;

/**
 * Собирает Node и Widget, созданные внутри toolbar() / widgets(), в дерево.
 *
 * Состояние статическое, но живёт только внутри одного синхронного вызова collect(): в нём нет ввода-вывода
 * с переключением корутин (хуки Swoole выключены), поэтому запросы не смешиваются.
 */
final class Collector
{
    /** @var list<list<Renderable>> */
    private static array $frames = [];

    /** @return list<Renderable> */
    public static function collect(Closure $builder): array
    {
        $saved = self::$frames;
        self::$frames = [[]];

        try {
            $returned = $builder();
            $items = self::$frames[0];
        } finally {
            self::$frames = $saved;
        }

        return $items !== [] ? $items : self::normalize($returned);
    }

    public static function add(Renderable $item): void
    {
        if (self::$frames !== []) {
            self::$frames[count(self::$frames) - 1][] = $item;
        }
    }

    public static function enter(): void
    {
        self::$frames[] = [];
    }

    /** @return list<Renderable> */
    public static function leave(): array
    {
        return array_pop(self::$frames) ?? [];
    }

    /** @return list<Renderable> */
    public static function normalize(mixed $value): array
    {
        if ($value instanceof Renderable) {
            return [$value];
        }

        return is_array($value) ? array_values(array_filter($value, static fn ($v) => $v instanceof Renderable)) : [];
    }
}
