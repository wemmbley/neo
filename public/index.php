<?php

declare(strict_types=1);

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
}, E_DEPRECATED);

use app\Bootstrap\Bootstrap;

#
# Задаём рут, dirname выходит на папку выше по умолчанию.
#
$root = dirname(__DIR__);

#
# Профилировщик (APP_PROFILER, PROFILER_DEEP в .env): xhprof стартует до фреймворка, чтобы профиль охватил весь запрос.
# Если профилировщик выключен, это одно чтение .env и выход. Профиль сохраняет HttpKernel, смотрите его в админке.
#
require_once $root . DIRECTORY_SEPARATOR . 'neo' . DIRECTORY_SEPARATOR . 'Diagnostic' . DIRECTORY_SEPARATOR . 'Profiler' . DIRECTORY_SEPARATOR . 'Standalone.php';
\Neo\Diagnostic\Profiler\Standalone::boot($root);

#
# Защита от DDoS (DDOS_EMERGENCY в .env): гейт стоит ДО фреймворка. При капче или редиректе
# приложение вообще не загружается. Если защита выключена (none), стоит один быстрый проход.
#
require_once $root . DIRECTORY_SEPARATOR . 'neo' . DIRECTORY_SEPARATOR . 'Security' . DIRECTORY_SEPARATOR . 'Ddos' . DIRECTORY_SEPARATOR . 'Standalone.php';
\Neo\Security\Ddos\Standalone::guard($root);

#
# Подключаем базовый конфиг бутстрапа.
#
$config = require $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

#
# Первый класс подключаем руками, дальше работает автозагрузка.
#
require_once $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Bootstrap' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

#
# Загружаем приложение.
#
$bootstrap = new Bootstrap($config);
$bootstrap->run();
