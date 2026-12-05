<?php

declare(strict_types=1);

namespace Modules\Admin\Widgets;

use Modules\Admin\Admin;
use Modules\Admin\UI;

/**
 * Виджет: класс с данными и Blade-шаблон. Вся логика, включая реакцию на смену периода, живёт в самом виджете.
 *
 *     class NewUsersWidget extends Widget
 *     {
 *         protected string $view = 'NewUsers';   // app/Admin/UI/Widgets/NewUsers.blade.php
 *
 *         // Данные по умолчанию: работают всегда (и когда у дашборда нет range(), и когда для периода нет обработчика).
 *         public function data(Admin $admin): array
 *         {
 *             return ['count' => User::query()->whereBetween('created_at', [$admin->from(), $admin->to()])->count()];
 *         }
 *
 *         // «Наблюдатель» периода: один метод на все. Вернули массив: он заменит data(). null: останется data().
 *         public function switcher(?string $from, string $to, Admin $admin): ?array
 *         {
 *             return match ($to) {
 *                 'today' => ['count' => 1],
 *                 '7d', '30d' => $this->weekly($admin),
 *                 default => null,
 *             };
 *         }
 *
 *         // Или по методу на период: onSwitch + ключ периода (7d -> onSwitch7d, all -> onSwitchAll, my-range -> onSwitchMyRange).
 *         // Он приоритетнее switcher(). Внутри можно менять сам виджет: $this->view('Other'), $this->class('ring-1'), $this->with('k', 'v').
 *         public function onSwitch7d(?string $from, Admin $admin): ?array
 *         {
 *             $this->class('ring-1 ring-blue-300');
 *
 *             return ['count' => 7];
 *         }
 *     }
 *
 * $from: период, с которого переключились (null при первой отрисовке страницы), $to: выбранный.
 * Обработчики вызываются только если у дашборда есть метод range(). Без него виджет всегда показывает data().
 * Не нужные аргументы можно не объявлять: onSwitch7d() подходит так же, как onSwitch7d(?string $from, Admin $admin).
 *
 * В шаблоне доступны $admin, $widget и ключи полученных данных. Данные периода: $admin->range(), $admin->from(), $admin->to().
 * При смене периода страница запрашивает только данные: шаблон не меняется (кроме случая, когда обработчик вызвал view()),
 * подставляется новая отрисовка виджета и классы его обёртки.
 */
abstract class Widget implements Renderable
{
    protected string $view = '';

    /** @var list<string> */
    private array $classes = [];

    /** @var array<string, mixed> */
    private array $resolved = [];

    /** @var array<string, mixed> */
    private array $extra = [];

    public static function make(): static
    {
        $widget = new static();
        Collector::add($widget);

        return $widget;
    }

    /**
     * Данные по умолчанию.
     *
     * @return array<string, mixed>
     */
    abstract public function data(Admin $admin): array;

    /**
     * Наблюдатель смены периода. Вернуть данные для периода $to или null (тогда сработает data()).
     *
     * @return array<string, mixed>|null
     */
    public function switcher(?string $from, string $to, Admin $admin): ?array
    {
        return null;
    }

    /**
     * Постоянный ключ виджета: по нему сохраняется личный порядок виджетов администратора. По умолчанию — полное имя класса
     * (`app-admin-widgets-totaluserswidget`). Если на дашборде два виджета одного класса, дайте им разные ключи.
     */
    public function key(): string
    {
        return strtolower(trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', static::class), '-'));
    }

    /** Показывать ли виджет этому пользователю (права на данные виджета). Скрытый виджет не рисуется и не занимает места. */
    public function visible(Admin $admin): bool
    {
        return true;
    }

    # ---------------------------------------------------------------- управление виджетом из обработчиков

    /** Добавить классы обёртке виджета. */
    public function class(string $classes): static
    {
        $this->classes[] = $classes;

        return $this;
    }

    /** Другой шаблон: `'NewUsersBig'` (UI/Widgets) или полное имя `ns::path`. */
    public function view(string $view): static
    {
        $this->view = $view;

        return $this;
    }

    /**
     * Добавить данные шаблона (перекрывают одноимённые из data()): `with('title', 'Неделя')` или `with(['a' => 1])`.
     *
     * @param array<string, mixed>|string $key
     */
    public function with(array|string $key, mixed $value = null): static
    {
        $this->extra = is_array($key) ? [...$this->extra, ...$key] : [...$this->extra, $key => $value];

        return $this;
    }

    # ---------------------------------------------------------------- отрисовка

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
        if (!$this->visible($admin)) {
            return '';
        }

        $id = $admin->nextWidgetId($this->key());

        $data = $this->periodData($admin) ?? $this->data($admin);
        $this->resolved = [...$data, ...$this->extra];

        $html = (string) view(UI::widget($this->view), ['admin' => $admin, 'widget' => $this] + $this->resolved);

        $classes = htmlspecialchars(implode(' ', $this->classes), ENT_QUOTES, 'UTF-8');
        $admin->rememberWidget($id, $html, $classes);

        return '<div data-admin-widget="' . $id . '" data-widget-key="' . htmlspecialchars($this->key(), ENT_QUOTES, 'UTF-8') . '" class="' . $classes . '">' . $html . '</div>';
    }

    /** Данные от наблюдателя периода (onSwitch<Ключ>() или switcher()), null — использовать data(). */
    private function periodData(Admin $admin): ?array
    {
        if (!$admin->hasRanges()) {
            return null;
        }

        $to = $admin->range();
        $from = $admin->previousRange();
        $method = 'onSwitch' . implode('', array_map('ucfirst', preg_split('/[^A-Za-z0-9]+/', $to, -1, PREG_SPLIT_NO_EMPTY) ?: []));

        if (method_exists($this, $method)) {
            $result = $this->{$method}($from, $admin);

            if (is_array($result)) {
                return $result;
            }
        }

        return $this->switcher($from, $to, $admin);
    }
}
