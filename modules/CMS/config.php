<?php

declare(strict_types=1);

/**
 * Настройки CMS. Копия для правки: app/Config/CMS.php (php cli publish --tag=cms).
 * Значения приложения сильнее значений модуля.
 */
return [
    #
    # Модуль включён. false: провайдер ничего не регистрирует (ни маршрутов, ни ресурсов, ни прав),
    # админка и ядро работают как без CMS.
    #
    'enabled' => env('CMS_ENABLED', true),
];
