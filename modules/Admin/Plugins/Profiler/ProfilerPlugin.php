<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Profiler;

use Modules\Admin\Admin;
use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\Workspace\Workspace;
use Neo\Network\Http\Facades\Route;

/**
 * Мониторинг → Профилировщик: профили конкретного роута (xhprof): граф вызовов, самое долгое, история запусков.
 *
 * Самостоятельная страница раздела «Мониторинг» со своей раскладкой (раньше была вкладкой аналитики, хотя к аналитике
 * не относится). Работает, только если профилировщик включён (APP_PROFILER) и пользователь root или admin
 * (см. ProfilerAccess); у остальных нет ни пункта меню, ни страницы.
 */
final class ProfilerPlugin extends Plugin
{
    public function id(): string
    {
        return 'profiler';
    }

    public function label(): string
    {
        return $this->t('label');
    }

    public function icon(): string
    {
        return 'fa-solid fa-stopwatch';
    }

    public function order(): int
    {
        return 35;
    }

    public function defaults(): array
    {
        return ['storage' => 'database'];
    }

    /** Доступ даёт не право monitoring.view, а роль root/admin при включённом профилировщике. */
    public function can(Admin $admin): bool
    {
        return ProfilerAccess::allows($admin->user());
    }

    public function routes(): void
    {
        $c = ProfilerController::class;

        Route::get('/monitoring/profiler', [$c, 'index'])->name('monitoring.profiler');
        Route::get('/monitoring/profiler/routes', [$c, 'routes'])->name('monitoring.profiler.routes');
        Route::get('/monitoring/profiler/runs', [$c, 'runs'])->name('monitoring.profiler.runs');
        Route::get('/monitoring/profiler/run', [$c, 'run'])->name('monitoring.profiler.run');
        Route::post('/monitoring/profiler/arm', [$c, 'arm'])->name('monitoring.profiler.arm');
        Route::post('/monitoring/profiler/disarm', [$c, 'disarm'])->name('monitoring.profiler.disarm');
        Route::post('/monitoring/profiler/forget', [$c, 'forget'])->name('monitoring.profiler.forget');
    }

    public function workspace(): Workspace
    {
        return Workspace::make()
            ->tab('profiler', $this->t('tabs.profiler'), 'fa-solid fa-stopwatch', [
                ['id' => 'route', 'title' => $this->t('widgets.route'), 'span' => 12],
                ['id' => 'graph', 'title' => $this->t('widgets.graph'), 'span' => 12],
                ['id' => 'history', 'title' => $this->t('widgets.history'), 'span' => 12],
            ]);
    }
}
