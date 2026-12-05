<?php

declare(strict_types=1);

namespace Modules\CMS\Observers;

use Modules\CMS\Models\MenuItem;
use Neo\Information\Persistence\ORM\Model;

/** Удаляет пункты вместе с меню. */
final class MenuObserver
{
    public function deleted(Model $menu): void
    {
        MenuItem::query()->where('menu_id', (int) $menu->getKey())->delete();
    }
}
