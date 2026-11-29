<?php

declare(strict_types=1);

namespace App\Admin\Dashboards;

use App\Admin\Widgets\NewUsersWidget;
use App\Admin\Widgets\TotalUsersWidget;
use Neo\Presentation\Admin\Dashboard as BaseDashboard;
use Neo\Presentation\Admin\Widgets\Node;

/** Главная страница админки. Фильтр периода в углу меняет только данные виджетов. */
class Dashboard extends BaseDashboard
{
    public function widgets(): mixed
    {
        return Node::make('div', function (): void {
            TotalUsersWidget::make();
            NewUsersWidget::make();
        })->class('grid gap-4 md:grid-cols-2 xl:grid-cols-3');
    }
}
