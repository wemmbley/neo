<?php

declare(strict_types=1);

namespace App\Admin\Widgets;

use App\Database\Models\User;
use Neo\Presentation\Admin\Admin;
use Neo\Presentation\Admin\Widgets\Widget;

/** Новые пользователи за выбранный период дашборда. */
class NewUsersWidget extends Widget
{
    protected string $view = 'NewUsers'; // app/Admin/UI/Widgets/NewUsers.blade.php

    public function data(Admin $admin): array
    {
        return [
            'count' => User::query()
                ->where('created_at', '>=', $admin->from())
                ->where('created_at', '<=', $admin->to())
                ->count(),
            'label' => $admin->rangeLabel(),
        ];
    }

    /**
     * Наблюдатель периода: на «7 дней» виджет подсвечивается рамкой (демо). Вернули null — работают данные data().
     * Другие периоды обрабатываются так же: onSwitchToday(), onSwitch30d(), onSwitchAll() или общий switcher().
     */
    public function onSwitch7d(?string $from, Admin $admin): ?array
    {
        $this->class('ring-1 ring-[#2d7ff9]/40 rounded-lg');

        return null;
    }
}
