<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Exceptions;

/** Цепочка редиректов длиннее разрешённой (`maxRedirects()`). */
final class TooManyRedirectsException extends HttpClientException {}
