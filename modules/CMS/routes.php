<?php

declare(strict_types=1);

use Modules\CMS\Http\PostAdminController;
use Modules\CMS\Http\PublicController;
use Neo\Network\Http\Facades\Route;

#
# Маршруты CMS. Публичные: страница записи и приватный предпросмотр. Служебные админки подключаются,
# только если админка есть (CMS без неё работает, просто без интерфейса).
#
Route::middleware(['web'])->group(function (): void {
    Route::get('/preview/{token}', [PublicController::class, 'preview'])->name('cms.preview');
    Route::get('/post/{slug}', [PublicController::class, 'post'])->name('cms.post');
});

if (config('admin.url') !== null && class_exists(\Modules\Admin\Http\Middleware\AdminAccess::class)) {
    Route::prefix(trim((string) config('admin.url', 'admin'), '/'))
        ->middleware(['admin'])
        ->name('admin.cms.')
        ->group(function (): void {
            Route::middleware([\Modules\Admin\Http\Middleware\AdminAccess::class])->group(function (): void {
                Route::post('/cms/posts/{id}/share', [PostAdminController::class, 'share'])->name('share.post');
            });
        });
}
