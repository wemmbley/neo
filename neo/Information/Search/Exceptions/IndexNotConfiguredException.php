<?php

declare(strict_types=1);

namespace Neo\Information\Search\Exceptions;

/**
 * Индекс не описан в app/Config/Search.php (ключ `indexes`).
 */
class IndexNotConfiguredException extends SearchException {}
