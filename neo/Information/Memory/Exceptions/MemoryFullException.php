<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Exceptions;

/**
 * В арене демона нет места под значение (даже после уплотнения).
 */
class MemoryFullException extends MemoryException {}
