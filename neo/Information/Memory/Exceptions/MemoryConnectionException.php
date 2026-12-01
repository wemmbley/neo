<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Exceptions;

/**
 * Демон `serve:memory` недоступен, оборвал соединение или не ответил вовремя.
 */
class MemoryConnectionException extends MemoryException {}
