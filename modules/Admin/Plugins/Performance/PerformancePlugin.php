<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Performance;

use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\Workspace\Workspace;
use Neo\Network\Http\Facades\Route;

/**
 * Мониторинг → Производительность: живые метрики сайта из демона `php cli serve:monitor`.
 *
 * Демон остаётся отдельным процессом (он принимает метрики воркеров по UDP и не должен жить в воркерах сайта).
 * Плагин показывает его данные внутри админки: запрос идёт с сервера админки к демону (MonitorClient), браузер
 * демон не видит. Нет демона: страница целиком заменяется красной ошибкой с жёлтой подсказкой запустить его.
 *
 * Настройки (config admin.plugins.performance): storage, permission, timeout (сек ожидания демона), cache_ttl (сек),
 * poll (период опроса в браузере, сек), window (окно графиков по умолчанию, минут), tolerance (сколько неудачных опросов
 * подряд терпеть, прежде чем заменить страницу ошибкой; разовый сбой интерфейс не стирает).
 */
final class PerformancePlugin extends Plugin
{
    public function id(): string
    {
        return 'performance';
    }

    public function label(): string
    {
        return $this->t('label');
    }

    public function icon(): string
    {
        return 'fa-solid fa-gauge-high';
    }

    public function order(): int
    {
        return 20;
    }

    public function defaults(): array
    {
        return ['storage' => 'database', 'timeout' => 3.0, 'cache_ttl' => 1, 'poll' => 2, 'window' => 5, 'tolerance' => 3];
    }

    public function routes(): void
    {
        Route::get('/monitoring/performance', [PerformanceController::class, 'index'])->name('monitoring.performance');
        Route::get('/monitoring/performance/data', [PerformanceController::class, 'data'])->name('monitoring.performance.data');
    }

    public function workspace(): Workspace
    {
        return Workspace::make()
            ->tab('overview', $this->t('tabs.overview'), 'fa-solid fa-gauge', [
                ['id' => 'kpi', 'title' => $this->t('widgets.kpi'), 'span' => 12],
                ['id' => 'rps', 'title' => $this->t('widgets.rps'), 'span' => 6],
                ['id' => 'latency', 'title' => $this->t('widgets.latency'), 'span' => 6],
                ['id' => 'system', 'title' => $this->t('widgets.system'), 'span' => 6],
                ['id' => 'cores', 'title' => $this->t('widgets.cores'), 'span' => 6],
            ])
            ->tab('routes', $this->t('tabs.routes'), 'fa-solid fa-route', [
                ['id' => 'routes', 'title' => $this->t('widgets.routes'), 'span' => 12],
            ])
            ->tab('workers', $this->t('tabs.workers'), 'fa-solid fa-microchip', [
                ['id' => 'workers', 'title' => $this->t('widgets.workers'), 'span' => 12],
                ['id' => 'processes', 'title' => $this->t('widgets.processes'), 'span' => 6],
                ['id' => 'top', 'title' => $this->t('widgets.top'), 'span' => 6],
            ])
            ->tab('slow', $this->t('tabs.slow'), 'fa-solid fa-hourglass-half', [
                ['id' => 'slow', 'title' => $this->t('widgets.slow'), 'span' => 12],
            ])
            ->tab('sql', $this->t('tabs.sql'), 'fa-solid fa-database', [
                ['id' => 'sql', 'title' => $this->t('widgets.sql'), 'span' => 12],
            ]);
    }
}
