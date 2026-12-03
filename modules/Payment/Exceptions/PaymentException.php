<?php

declare(strict_types=1);

namespace Modules\Payment\Exceptions;

use RuntimeException;

/** Любая ошибка платёжного модуля: сеть, ответ провайдера, конфигурация. */
class PaymentException extends RuntimeException {}
