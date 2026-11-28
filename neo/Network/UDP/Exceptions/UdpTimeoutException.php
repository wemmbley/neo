<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Exceptions;

/** Ответ не пришёл за отведённое время (после всех повторов). */
final class UdpTimeoutException extends UdpException {}
