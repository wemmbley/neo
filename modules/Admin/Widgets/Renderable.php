<?php

declare(strict_types=1);

namespace Modules\Admin\Widgets;

use Modules\Admin\Admin;

interface Renderable
{
    public function render(Admin $admin): string;
}
