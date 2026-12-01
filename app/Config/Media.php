<?php

declare(strict_types=1);

#
# Медиабиблиотека (neo/Information/Media). Здесь переопределяются только нужные ключи;
# полный список с описанием: neo/Information/Media/config.php и docs/Specifications/Media Specification.md.
#
return [

    # Диск оригиналов: ключ из app/Config/Storage.php (public отдаётся по URL, local закрыт).
    'disk' => env('MEDIA_DISK', 'public'),

    # Лимит размера одного файла, байт.
    'max_file_size' => 10 * 1024 * 1024,

    # true = тяжёлые конверсии идут в фон (TaskDispatcher), иначе выполняются сразу.
    'queue_conversions' => false,
];
