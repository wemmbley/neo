<?php

declare(strict_types=1);

use Neo\Diagnostic\DebugBar\DebugBar;
use Neo\Diagnostic\DebugBar\Http\DebugBarController;
use Neo\Network\Http\Facades\Route;

# Без middleware: ни сессии, ни куки, ни CSRF. Доступ ограничивает сам контроллер (APP_DEBUGBAR, DEBUGBAR_IPS).
Route::group(['prefix' => trim((string) DebugBar::config('route', '_neo/debugbar'), '/')], static function (): void {
    Route::get('/assets/{file}', [DebugBarController::class, 'asset'])->where('file', '(?:bar\.js|bar\.css|export\.js)');
    Route::get('/latest', [DebugBarController::class, 'latest']);
    Route::get('/{id}', [DebugBarController::class, 'show'])->where('id', '[a-f0-9]{24}');
});
