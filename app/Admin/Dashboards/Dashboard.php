<?php

declare(strict_types=1);

namespace App\Admin\Dashboards;

use App\Admin\Widgets\NewUsersWidget;
use App\Admin\Widgets\TotalUsersWidget;
use Neo\Presentation\Admin\Dashboard as BaseDashboard;
use Neo\Presentation\Admin\Range;
use Neo\Presentation\Admin\Widgets\Node;

/**
 * Главная страница админки. Выборка периода в углу задаётся методом range() этого дашборда: удалите метод,
 * и переключатель исчезнет, а виджеты будут показывать свои данные по умолчанию.
 */
class Dashboard extends BaseDashboard
{
    /** @return list<Range> периоды переключателя; ->default() — какой выбран при открытии. */
    public function range(): array
    {
        return [
            Range::today(),
            Range::days(7)->default(),
            Range::days(30),
            Range::months(6, 'admin.range.half_year'),
            Range::years(1),
            Range::all(),
        ];
    }

    public function widgets(): mixed
    {
        return Node::make('div', function (): void {
            TotalUsersWidget::make();
            NewUsersWidget::make();
        })->class('grid gap-4 md:grid-cols-2 xl:grid-cols-3');
    }
}
