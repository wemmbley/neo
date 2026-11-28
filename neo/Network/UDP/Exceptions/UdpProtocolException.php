<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Exceptions;

/** Запрос нельзя закодировать или ответ не соответствует схеме протокола. */
final class UdpProtocolException extends UdpException {}
