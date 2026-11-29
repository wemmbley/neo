<?php

declare(strict_types=1);

namespace App\Admin\Widgets;

use App\Database\Models\User;
use Neo\Presentation\Admin\Admin;
use Neo\Presentation\Admin\Widgets\Widget;

/** Новые пользователи за выбранный период дашборда. */
class NewUsersWidget extends Widget
{
    protected string $view = 'admin.widgets.new-users';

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
}
