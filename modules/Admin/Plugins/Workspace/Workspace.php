<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Workspace;

/**
 * Описание страницы плагина: вкладки и виджеты в них. Это «что можно настроить»; «как настроил админ» хранит LayoutManager.
 *
 *     Workspace::make()
 *         ->tab('overview', 'Обзор', 'fa-solid fa-gauge', [
 *             ['id' => 'kpi', 'title' => 'Показатели', 'span' => 12],
 *             ['id' => 'rps', 'title' => 'Запросы в секунду', 'span' => 6],
 *         ])
 *         ->tab('slow', 'Медленные', 'fa-solid fa-hourglass-half', [...], visible: false);
 *
 * span — ширина виджета в сетке из 12 колонок (на узких экранах всегда 12). visible: false — вкладка (виджет)
 * по умолчанию спрятана, администратор добавляет её сам.
 */
final class Workspace
{
    /** @var array<string, array{id: string, title: string, icon: string, visible: bool, widgets: array<string, array{id: string, title: string, span: int, visible: bool}>}> */
    private array $tabs = [];

    public static function make(): self
    {
        return new self();
    }

    /** @param list<array{id: string, title: string, span?: int, visible?: bool}> $widgets */
    public function tab(string $id, string $title, string $icon, array $widgets = [], bool $visible = true): self
    {
        $list = [];

        foreach ($widgets as $widget) {
            $list[$widget['id']] = [
                'id' => $widget['id'],
                'title' => $widget['title'],
                'span' => max(1, min(12, (int) ($widget['span'] ?? 12))),
                'visible' => (bool) ($widget['visible'] ?? true),
            ];
        }

        $this->tabs[$id] = ['id' => $id, 'title' => $title, 'icon' => $icon, 'visible' => $visible, 'widgets' => $list];

        return $this;
    }

    /** @return array<string, array<string, mixed>> */
    public function tabs(): array
    {
        return $this->tabs;
    }
}
