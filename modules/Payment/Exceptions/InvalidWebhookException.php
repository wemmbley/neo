<?php

declare(strict_types=1);

namespace Modules\Payment\Exceptions;

/** Вебхук не прошёл проверку подлинности или содержит некорректное тело. Обрабатывать такое уведомление нельзя. */
final class InvalidWebhookException extends PaymentException {}
