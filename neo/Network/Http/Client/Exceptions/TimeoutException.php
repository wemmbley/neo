<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

/** Превышено время ожидания (cURL error 28 или общий дедлайн запроса с редиректами). */
final class TimeoutException extends ConnectionException {}
