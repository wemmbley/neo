<?php

declare(strict_types=1);

namespace App\Admin\Widgets;

use App\Database\Models\User;
use Neo\Presentation\Admin\Admin;
use Neo\Presentation\Admin\Widgets\Widget;

/** Всего пользователей (не зависит от периода). */
class TotalUsersWidget extends Widget
{
    protected string $view = 'admin.widgets.total-users';

    public function data(Admin $admin): array
    {
        return ['total' => User::query()->count()];
    }
}
