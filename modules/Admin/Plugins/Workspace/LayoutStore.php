<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Workspace;

use Modules\Admin\Plugins\Plugin;
use Neo\Network\Http\Request;

/** Где хранится личная раскладка администратора. Реализации: БД и cookie (выбирается настройкой плагина storage). */
interface LayoutStore
{
    /** @return array<string, mixed>|null */
    public function get(Plugin $plugin, Request $request): ?array;

    /** @param array<string, mixed> $layout */
    public function put(Plugin $plugin, Request $request, array $layout): void;

    public function forget(Plugin $plugin, Request $request): void;
}
