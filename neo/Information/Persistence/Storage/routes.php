<?php

declare(strict_types=1);

use Neo\Information\Persistence\Storage\Http\ServeController;
use Neo\Network\Http\Facades\Route;

#
# Запасная отдача публичного диска приложением (config storage.route). Статика из public/storage приоритетнее.
#
Route::get('/' . trim((string) config('storage.route.prefix', 'storage'), '/') . '/{path}', [ServeController::class, 'show'])
    ->where('path', '.+')
    ->name('storage.serve');
