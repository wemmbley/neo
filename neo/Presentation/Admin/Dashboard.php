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
    public static string $title = 'admin::ui.menu.dashboard';

    /** Дерево Node/Widget: собирается из make() внутри метода или возвращается из него. */
    abstract public function widgets(): mixed;

    # Выборка периода НЕ объявлена здесь намеренно: она принадлежит конкретному дашборду.
    #
    # Нет метода range() в вашем дашборде: переключателя нет, виджеты показывают свои данные по умолчанию (data()).
    # Есть range(): над виджетами появляется переключатель, а виджеты могут переопределять данные под период
    # (onSwitch7d(), switcher() в классе виджета, см. Widgets\Widget).
    #
    #     public function range(): array
    #     {
    #         return [Range::today(), Range::days(7)->default(), Range::months(6, 'Полгода'), Range::years(1), Range::all()];
    #         // или коротко: ['today' => 'Сегодня', '7d' => '7 дней', '6m' => 'Полгода', 'all' => 'Всё время']
    #     }
    #
    # Вёрстка переключателя: php cli admin:publish range-switch.
}
