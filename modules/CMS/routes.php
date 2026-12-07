<?php

declare(strict_types=1);

use Modules\CMS\Http\CommentController;
use Modules\CMS\Http\ContentAdminController;
use Modules\CMS\Http\PublicController;
use Modules\CMS\Http\SeoController;
use Neo\Network\Http\Facades\Route;

#
# Маршруты CMS. Публичные: запись, приватный предпросмотр и страницы в корне (fallback: после всех остальных
# маршрутов, поэтому маршруты приложения сильнее) и приём комментариев. Служебные админки подключаются, только если админка есть
# (CMS без неё работает, просто без интерфейса).
#
Route::middleware(['web'])->group(function (): void {
    Route::get('/preview/{token}', [PublicController::class, 'preview'])->name('cms.preview');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('cms.sitemap');
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('cms.robots');
    Route::get('/post/{slug}', [PublicController::class, 'post'])->name('cms.post');
    Route::post('/cms/comments', [CommentController::class, 'store'])->name('cms.comments.store');
    Route::fallback([PublicController::class, 'fallback']);
});

if (config('admin.url') !== null && class_exists(\Modules\Admin\Http\Middleware\AdminAccess::class)) {
    Route::prefix(trim((string) config('admin.url', 'admin'), '/'))
        ->middleware(['admin'])
        ->name('admin.cms.')
        ->group(function (): void {
            Route::middleware([\Modules\Admin\Http\Middleware\AdminAccess::class])->group(function (): void {
                Route::post('/cms/{type}/{id}/share', [ContentAdminController::class, 'share'])->name('share');
                Route::get('/cms/preview/page/{id}', [ContentAdminController::class, 'pagePreview'])->name('preview.page');
            });
        });
}
