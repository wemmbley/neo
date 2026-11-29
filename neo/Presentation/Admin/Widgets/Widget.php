<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Widgets;

use Neo\Presentation\Admin\Admin;

/**
 * Виджет: класс с данными и Blade-шаблон.
 *
 *     class TotalUsersWidget extends Widget
 *     {
 *         protected string $view = 'admin.widgets.total-users';
 *
 *         public function data(Admin $admin): array
 *         {
 *             return ['total' => User::query()->count()];
 *         }
 *     }
 *
 * В шаблоне доступны $admin, $widget (поля data() читаются как $widget->total) и сами ключи data().
 * Диапазон дашборда: $admin->range(), $admin->from(), $admin->to(). При смене диапазона шаблон
 * не меняется: страница заново запрашивает только данные и подставляет перерисованный виджет.
 */
abstract class Widget implements Renderable
{
    protected string $view = '';

    /** @var list<string> */
    private array $classes = [];

    /** @var array<string, mixed> */
    private array $resolved = [];

    public static function make(): static
    {
        $widget = new static();
        Collector::add($widget);

        return $widget;
    }

    /** @return array<string, mixed> */
    abstract public function data(Admin $admin): array;

    public function class(string $classes): static
    {
        $this->classes[] = $classes;

        return $this;
    }

    public function __get(string $name): mixed
    {
        return $this->resolved[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return isset($this->resolved[$name]);
    }

    public function render(Admin $admin): string
    {
        $id = $admin->nextWidgetId();
        $this->resolved = $this->data($admin);

        $inner = (string) view($this->view, ['admin' => $admin, 'widget' => $this] + $this->resolved);
        $admin->rememberWidget($id, $inner);

        return '<div data-admin-widget="' . $id . '" class="' . htmlspecialchars(implode(' ', $this->classes), ENT_QUOTES, 'UTF-8') . '">' . $inner . '</div>';
    }
}
