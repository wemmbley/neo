<?php

declare(strict_types=1);

namespace Modules\Payment\Exceptions;

/** Запрошен драйвер, которого нет в модуле и который не добавлен через extend(). */
final class UnknownDriverException extends PaymentException {}
