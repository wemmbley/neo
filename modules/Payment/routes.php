<?php

declare(strict_types=1);

use Modules\Payment\Http\WebhookController;
use Neo\Network\Http\Facades\Route;

#
# Приём уведомлений провайдеров. Без групп middleware: у вебхука нет ни сессии, ни CSRF-токена,
# его подлинность проверяет драйвер по подписи провайдера.
#
Route::post(
    trim((string) config('payment.webhook_path', 'payment/webhook'), '/') . '/{driver}',
    [WebhookController::class, 'handle'],
)->name('payment.webhook');
