<?php

declare(strict_types=1);

namespace Modules\Admin\Menu;

use Modules\Admin\Resource;

/**
 * Пункт меню: ссылка на ресурс или произвольный адрес.
 *
 *     MenuItem::make('Роли', RoleResource::class)->icon('shield-halved')->withBadge();
 *     MenuItem::make('Документация')->url('https://example.com')->target('_blank');
 *
 * Значение бейджа берётся из `Resource::badge()` (по умолчанию — число записей модели).
 */
final class MenuItem extends MenuNode
{
    /** @var class-string<Resource>|null */
    public ?string $resource = null;

    public ?string $singular = null;

    public ?string $pluralLabel = null;

    public ?string $url = null;

    public ?string $target = null;

    public bool $badge = false;

    public ?string $badgeClass = null;

    private function __construct() {}

    /** @param class-string<Resource>|null $resource */
    public static function make(string $label, ?string $resource = null): self
    {
        $item = new self();
        $item->label = $label;
        $item->resource = $resource !== null ? ltrim($resource, '\\') : null;

        return $item;
    }

    /** Название одной записи ресурса (заголовки «Создать …», крошки). По умолчанию — подпись пункта. */
    public function label(string $label): self
    {
        $this->singular = $label;

        return $this;
    }

    /** Название списка записей (заголовок страницы). По умолчанию — подпись пункта. */
    public function pluralLabel(string $label): self
    {
        $this->pluralLabel = $label;

        return $this;
    }

    public function url(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function target(string $target): self
    {
        $this->target = $target;

        return $this;
    }

    public function withBadge(bool $on = true): self
    {
        $this->badge = $on;

        return $this;
    }

    /** Цвет бейджа (классы фона и текста). */
    public function badgeClass(string $class): self
    {
        $this->badgeClass = $class;

        return $this;
    }
}
