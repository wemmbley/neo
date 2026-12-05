<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

use ArrayAccess;

/**
 * Объект $page в Blade-файле страницы. Даёт все поля, которые редактируются в ресурсе: колонки (title, slug, excerpt,
 * status, published_at, updated_at), дополнительные поля из app/Admin/CMS/Resources, SEO (seo_title ...), categories и tags
 * (названия), а также url и image. Читается как свойство: {{ $page->title }}; отсутствующее поле даёт null, а не ошибку.
 */
final class PageContext implements ArrayAccess
{
    /** @param array<string, mixed> $values */
    public function __construct(private readonly array $values) {}

    public function __get(string $name): mixed
    {
        return $this->values[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->values[$name] ?? $default;
    }

    /** Документ редактора (Wysiwyg) поля как готовый HTML: {!! $page->html('content') !!}. */
    public function html(string $field): string
    {
        return DocRenderer::render($this->values[$field] ?? null);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->values[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->values[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('$page только для чтения.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('$page только для чтения.');
    }
}
