<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

use Closure;

/**
 * Массовое действие над выбранными записями таблицы.
 *
 *     Action::make('publish', 'Опубликовать')->handle(fn (array $records) => ...);
 *
 * Встроенные: delete (в корзину или навсегда из корзины) и restore (только в корзине).
 * Если действие подтверждается, UI спрашивает confirm().
 */
final class Action
{
    private ?Closure $handler = null;
    private ?string $icon = null;
    private bool $danger = false;
    private ?string $confirm = null;
    private ?string $ability = null;

    private function __construct(public readonly string $name, public readonly string $label) {}

    public static function make(string $name, ?string $label = null): self
    {
        return new self($name, $label ?? $name);
    }

    /** @param Closure(list<\Neo\Information\Persistence\ORM\Model>): mixed $handler */
    public function handle(Closure $handler): self
    {
        $this->handler = $handler;

        return $this;
    }

    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function danger(bool $danger = true): self
    {
        $this->danger = $danger;

        return $this;
    }

    public function confirm(?string $text = null): self
    {
        $this->confirm = $text ?? (string) __('admin::ui.common.confirm');

        return $this;
    }

    /** Способность политики (update, delete ...), нужная для запуска. */
    public function can(string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

    public function handler(): ?Closure
    {
        return $this->handler;
    }

    public function ability(): string
    {
        return $this->ability ?? 'update';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->label,
            'icon' => $this->icon,
            'danger' => $this->danger,
            'confirm' => $this->confirm,
        ];
    }
}
