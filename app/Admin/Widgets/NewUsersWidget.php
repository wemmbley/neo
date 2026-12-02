<?php

declare(strict_types=1);

namespace App\Admin\Widgets;

use App\Database\Models\User;
use Modules\Admin\Admin;
use Modules\Admin\Widgets\Widget;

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
}
