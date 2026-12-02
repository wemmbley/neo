<?php

declare(strict_types=1);

namespace Neo\Communication\Telegram;

use RuntimeException;

/**
 * Ошибка Telegram Bot API. Токен в текст ошибки не попадает никогда.
 */
class TelegramException extends RuntimeException {}
