<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Logs;

use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\Workspace\Workspace;
use Neo\Network\Http\Facades\Route;

/**
 * Мониторинг → Логи: просмотр файлов из app/Storage/Logs в читаемом виде (уровни, фильтры, IP, исключения с трассой).
 *
 * Только чтение: файлы не меняются и не удаляются. Читаются с конца блоками (LogReader), поэтому открытие
 * многогигабайтного лога стоит столько же, сколько открытие маленького.
 *
 * Настройки (config admin.plugins.logs): storage, permission, path (папка логов), page_size, max_scan (байт за один запрос).
 */
final class LogsPlugin extends Plugin
{
    public function id(): string
    {
        return 'logs';
    }

    public function label(): string
    {
        return $this->t('label');
    }

    public function icon(): string
    {
        return 'fa-solid fa-file-lines';
    }

    public function order(): int
    {
        return 30;
    }

    public function defaults(): array
    {
        return ['storage' => 'database', 'path' => null, 'page_size' => 50, 'max_scan' => 8 * 1024 * 1024];
    }

    public function reader(): LogReader
    {
        return new LogReader(
            (string) ($this->settings('path') ?: base_path('app/Storage/Logs')),
            max(65536, (int) $this->settings('max_scan', 8 * 1024 * 1024)),
        );
    }

    public function routes(): void
    {
        Route::get('/monitoring/logs', [LogsController::class, 'index'])->name('monitoring.logs');
        Route::get('/monitoring/logs/data', [LogsController::class, 'data'])->name('monitoring.logs.data');
        Route::get('/monitoring/logs/summary', [LogsController::class, 'summary'])->name('monitoring.logs.summary');
        Route::get('/monitoring/logs/files', [LogsController::class, 'files'])->name('monitoring.logs.files');
        Route::get('/monitoring/logs/download', [LogsController::class, 'download'])->name('monitoring.logs.download');
        Route::get('/monitoring/logs/source', [LogsController::class, 'source'])->name('monitoring.logs.source');
    }

    public function workspace(): Workspace
    {
        return Workspace::make()
            ->tab('journal', $this->t('tabs.journal'), 'fa-solid fa-list', [
                ['id' => 'journal', 'title' => $this->t('widgets.journal'), 'span' => 12],
            ])
            ->tab('summary', $this->t('tabs.summary'), 'fa-solid fa-chart-column', [
                ['id' => 'levels', 'title' => $this->t('widgets.levels'), 'span' => 12],
                ['id' => 'timeline', 'title' => $this->t('widgets.timeline'), 'span' => 12],
                ['id' => 'ips', 'title' => $this->t('widgets.ips'), 'span' => 6],
                ['id' => 'messages', 'title' => $this->t('widgets.messages'), 'span' => 6],
                ['id' => 'paths', 'title' => $this->t('widgets.paths'), 'span' => 6],
            ])
            ->tab('files', $this->t('tabs.files'), 'fa-solid fa-folder-open', [
                ['id' => 'files', 'title' => $this->t('widgets.files'), 'span' => 12],
            ], visible: true);
    }
}
