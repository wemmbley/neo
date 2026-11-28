<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

/** В тестах включён `Http::preventStrayRequests()`, а запрос не совпал ни с одной заглушкой `Http::fake()`. */
final class StrayRequestException extends HttpClientException {}
