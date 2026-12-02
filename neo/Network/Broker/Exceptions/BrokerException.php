<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Exceptions;

use RuntimeException;

/** Любая ошибка брокера: отказ команды, недоступность, таймаут. */
class BrokerException extends RuntimeException {}
