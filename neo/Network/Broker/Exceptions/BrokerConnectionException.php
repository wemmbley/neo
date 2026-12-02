<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Exceptions;

/** Нет связи с брокером (не запущен, порвано соединение, таймаут). */
class BrokerConnectionException extends BrokerException {}
