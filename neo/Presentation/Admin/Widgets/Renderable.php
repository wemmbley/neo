<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Widgets;

use Neo\Presentation\Admin\Admin;

interface Renderable
{
    public function render(Admin $admin): string;
}
