<?php

declare(strict_types=1);

use Neo\Network\Http\Facades\Route;
use Neo\Network\Http\Request;
use Modules\Admin\Http\AdminController;
use Modules\Admin\Http\AuthController;
use Modules\Admin\Http\ExplorerController;
use Modules\Admin\Http\Middleware\AdminAccess;
use Modules\Admin\Plugins\PluginManager;

#
# Маршруты админки. Порядок важен: статические адреса раньше «/{resource}/{id}».
#
Route::prefix(trim((string) config('admin.url', 'admin'), '/'))
    ->middleware(['admin'])
    ->name('admin.')
    ->group(function (): void {
        Route::get('/login', [AuthController::class, 'form'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware(['throttle:admin-login'])->name('login.attempt');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('/theme/{code}', [AdminController::class, 'theme'])->name('theme');
        Route::post('/locale/{code}', [AdminController::class, 'locale'])->name('locale');

        Route::middleware([AdminAccess::class])->group(function (): void {
            Route::get('/', fn () => redirect('/' . trim((string) config('admin.url', 'admin'), '/') . '/dashboard'))->name('home');
            Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
            Route::get('/dashboard/widgets', [AdminController::class, 'widgets'])->name('dashboard.widgets');

            Route::post('/notifications/read', [AdminController::class, 'notificationsRead'])->name('notifications.read');
            Route::get('/monitoring', [AdminController::class, 'monitoring'])->name('monitoring');
            Route::get('/updates', [AdminController::class, 'updates'])->name('updates');

            # Проводник (универсальный файловый менеджер): /explorer/<провайдер>. Строго до «/{resource}».
            Route::get('/explorer/{provider}', [ExplorerController::class, 'page'])->name('explorer');
            Route::get('/explorer/{provider}/api/list', [ExplorerController::class, 'list'])->name('explorer.list');
            Route::post('/explorer/{provider}/api/{action}', [ExplorerController::class, 'action'])->name('explorer.action');

            # Плагины раздела «Мониторинг»: /monitoring/<плагин>. Строго до «/{resource}».
            PluginManager::routes();

            Route::get('/{resource}', [AdminController::class, 'index'])->name('index');
            Route::post('/{resource}/data', [AdminController::class, 'data'])->name('data');
            Route::get('/{resource}/create', [AdminController::class, 'create'])->name('create');
            Route::post('/{resource}', [AdminController::class, 'store'])->name('store');
            Route::get('/{resource}/export', [AdminController::class, 'export'])->name('export');
            Route::post('/{resource}/import', [AdminController::class, 'import'])->name('import');
            Route::get('/{resource}/options/{field}', [AdminController::class, 'options'])->name('options');
            Route::post('/{resource}/actions/{action}', [AdminController::class, 'action'])->name('action');
            Route::get('/{resource}/{id}', [AdminController::class, 'show'])->name('show');
            Route::get('/{resource}/{id}/edit', [AdminController::class, 'edit'])->name('edit');
            Route::put('/{resource}/{id}', [AdminController::class, 'update'])->name('update');
            Route::get('/{resource}/{id}/delete', [AdminController::class, 'confirmDelete'])->name('delete');
            Route::post('/{resource}/{id}/delete', [AdminController::class, 'destroy'])->name('destroy');
        });
    });

#
# Публичные маршруты плагинов (приём событий аналитики): вне группы admin, без сессии и CSRF.
#
PluginManager::publicRoutes();
