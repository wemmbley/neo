<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

/**
 * Главная страница админки (config admin.dashboard).
 *
 *     class Dashboard extends \Neo\Presentation\Admin\Dashboard
 *     {
 *         public function widgets(): mixed
 *         {
 *             Node::make('div', function () { TotalUsersWidget::make(); })->class('grid grid-cols-3 gap-4');
 *         }
 *     }
 */
abstract class Dashboard
{
    public static string $title = 'Дашборд';

    /** Дерево Node/Widget: собирается из make() внутри метода или возвращается из него. */
    abstract public function widgets(): mixed;

    /**
     * Фильтр периода в углу: ключ => подпись. Ключи: today, yesterday, Nd (7d, 30d ...).
     *
     * @return array<string, string>
     */
    public function ranges(): array
    {
        return ['today' => 'Сегодня', '7d' => '7 дней', '30d' => '30 дней'];
    }

    public function defaultRange(): string
    {
        return '7d';
    }
}
