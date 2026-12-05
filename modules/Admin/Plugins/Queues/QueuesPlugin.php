<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Queues;

use Modules\Admin\Admin;
use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\Workspace\Workspace;
use Neo\Network\Http\Facades\Route;

/**
 * Очереди: что сейчас делает очередь задач (по аналогии с Laravel Telescope / Horizon, базовый набор).
 *
 *   Очереди        размеры очередей, пропускная способность за час, ошибки, время выполнения и ожидания, топ задач
 *   Задачи         история попыток (успех, повтор, провал) с поиском, ожидающие/отложенные задачи (драйвер database)
 *   Провалившиеся  failed_jobs: исключение, повторить, удалить, повторить все
 *   Воркеры        живые процессы `php cli serve:queue`: статус, текущая задача, счётчики, память
 *
 * Данные пишет QueueRecorder (ядро, neo/Foundation/Queue/Monitor) из процесса воркера; плагин только читает.
 * Повтор и удаление требуют права manage_permission (по умолчанию monitoring.manage).
 *
 * Настройки (config admin.plugins.queues): storage, permission, manage_permission, poll (сек), page_size.
 */
final class QueuesPlugin extends Plugin
{
    public function id(): string
    {
        return 'queues';
    }

    public function label(): string
    {
        return $this->t('label');
    }

    public function icon(): string
    {
        return 'fa-solid fa-layer-group';
    }

    public function order(): int
    {
        return 40;
    }

    public function defaults(): array
    {
        return ['storage' => 'database', 'manage_permission' => 'monitoring.manage', 'poll' => 5, 'page_size' => 50];
    }

    public function canManage(Admin $admin): bool
    {
        $permission = (string) $this->settings('manage_permission', 'monitoring.manage');
        $user = $admin->user();

        return $permission === '' || ($user !== null && method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo($permission));
    }

    /** Отдельный отсек «Очереди». */
    public function section(): string
    {
        return (string) $this->settings('section', 'queues');
    }

    /** Обычный список ссылок (не выпадающий): Очереди, Задачи, Провалившиеся, Воркеры. */
    public function menu(Admin $admin, string $path): array
    {
        $items = [];
        $icons = ['overview' => 'fa-solid fa-layer-group', 'jobs' => 'fa-solid fa-list-check', 'failed' => 'fa-solid fa-circle-xmark', 'workers' => 'fa-solid fa-microchip'];

        foreach (['overview' => '', 'jobs' => 'jobs', 'failed' => 'failed', 'workers' => 'workers'] as $key => $suffix) {
            $url = $this->url($suffix);
            $item = $this->link($this->t('tabs.' . $key), $url, $icons[$key], $path);
            # Пункты ведут на разные адреса одной страницы: активен только точный.
            $item['active'] = rtrim($path, '/') === $url;
            $items[] = $item;
        }

        return $items;
    }

    public function routes(): void
    {
        $c = QueuesController::class;

        Route::get('/monitoring/queues', [$c, 'overview'])->name('monitoring.queues');
        Route::get('/monitoring/queues/jobs', [$c, 'jobsPage'])->name('monitoring.queues.jobs');
        Route::get('/monitoring/queues/failed', [$c, 'failedPage'])->name('monitoring.queues.failed');
        Route::get('/monitoring/queues/workers', [$c, 'workersPage'])->name('monitoring.queues.workers');

        Route::get('/monitoring/queues/api/overview', [$c, 'apiOverview']);
        Route::get('/monitoring/queues/api/jobs', [$c, 'apiJobs']);
        Route::get('/monitoring/queues/api/pending', [$c, 'apiPending']);
        Route::get('/monitoring/queues/api/failed', [$c, 'apiFailed']);
        Route::get('/monitoring/queues/api/workers', [$c, 'apiWorkers']);
        Route::post('/monitoring/queues/api/failed/retry', [$c, 'retry']);
        Route::post('/monitoring/queues/api/failed/forget', [$c, 'forget']);
        Route::post('/monitoring/queues/api/failed/flush', [$c, 'flush']);
    }

    public function workspace(): Workspace
    {
        return Workspace::make()
            ->tab('overview', $this->t('tabs.overview'), 'fa-solid fa-gauge', [
                ['id' => 'kpi', 'title' => $this->t('widgets.kpi'), 'span' => 12],
                ['id' => 'throughput', 'title' => $this->t('widgets.throughput'), 'span' => 8],
                ['id' => 'queues', 'title' => $this->t('widgets.queues'), 'span' => 4],
                ['id' => 'top', 'title' => $this->t('widgets.top'), 'span' => 12],
            ])
            ->tab('jobs', $this->t('tabs.jobs'), 'fa-solid fa-list-check', [
                ['id' => 'pending', 'title' => $this->t('widgets.pending'), 'span' => 12],
                ['id' => 'jobs', 'title' => $this->t('widgets.jobs'), 'span' => 12],
            ])
            ->tab('failed', $this->t('tabs.failed'), 'fa-solid fa-circle-xmark', [
                ['id' => 'failed', 'title' => $this->t('widgets.failed'), 'span' => 12],
            ])
            ->tab('workers', $this->t('tabs.workers'), 'fa-solid fa-microchip', [
                ['id' => 'workers', 'title' => $this->t('widgets.workers'), 'span' => 12],
            ]);
    }
}
