<?php

declare(strict_types=1);

namespace App\Admin\Widgets;

use App\Database\Models\User;
use Neo\Presentation\Admin\Admin;
use Neo\Presentation\Admin\Widgets\Widget;

/** Всего пользователей (не зависит от периода). */
class TotalUsersWidget extends Widget
{
    protected string $view = 'TotalUsers'; // app/Admin/UI/Widgets/TotalUsers.blade.php

    public function data(Admin $admin): array
    {
        return ['total' => User::query()->count()];
    }
}
