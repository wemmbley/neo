<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

use RuntimeException;

/** Общая ошибка HTTP-клиента. Все остальные исключения модуля наследуют её. */
class HttpClientException extends RuntimeException {}
