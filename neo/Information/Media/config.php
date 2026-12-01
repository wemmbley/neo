<?php

declare(strict_types=1);

use Neo\Information\Media\Models\Media;
use Neo\Information\Media\Support\DefaultPathGenerator;
use Neo\Information\Media\Support\GdImageGenerator;

# Конфиг медиабиблиотеки по умолчанию. Значения из app/Config/Media.php сильнее
# (верхний уровень ключей заменяется целиком, как у остальных пакетов Neo).
return [

    # Диск оригиналов (ключ из storage.disks). Для публичных картинок: public.
    'disk' => env('MEDIA_DISK', 'public'),

    # Диск конверсий. null = тот же, что у оригинала.
    'conversions_disk' => null,

    # Класс модели медиа: можно подменить своим наследником Media.
    'model' => Media::class,

    # Лимит размера файла в байтах (null = без лимита). Коллекция может задать свой, меньший.
    'max_file_size' => 10 * 1024 * 1024,

    # Генератор путей файлов на диске и его префикс (например, 'media/').
    'path_generator' => DefaultPathGenerator::class,
    'path_prefix' => '',

    # Генераторы растровой основы для конверсий (первый подошедший по mime).
    # Свой генератор (pdf, видео) реализует Contracts\ImageGenerator.
    'image_generators' => [
        GdImageGenerator::class,
    ],

    # Предельные размеры исходной картинки в пикселях (защита от «бомб»).
    'image_limits' => ['max_width' => 10000, 'max_height' => 10000],

    # true = конверсии по умолчанию уходят в TaskDispatcher (фон), false = выполняются сразу.
    # Конкретная конверсия переопределяет: ->queued() / ->nonQueued().
    'queue_conversions' => false,

    # true = к URL добавляется ?v=<updated_at>, чтобы сбрасывать кеш браузера и CDN.
    'version_urls' => false,

    # Запрещённые типы по СОДЕРЖИМОМУ файла. Чтобы разрешить SVG, уберите его отсюда:
    # SVG и HTML исполняют скрипты, если отдавать их с вашего домена как есть.
    'denied_mime_types' => [
        'text/html',
        'application/xhtml+xml',
        'image/svg+xml',
        'text/javascript',
        'application/javascript',
        'text/x-php',
        'application/x-php',
        'application/x-httpd-php',
        'text/x-shellscript',
        'application/x-sh',
        'application/x-msdownload',
        'application/x-dosexec',
        'application/x-executable',
        'application/x-mach-binary',
        'application/x-java-archive',
    ],

    # Расширения, которые нельзя сохранить, если тип файла не удалось определить по содержимому.
    # Для известных типов расширение всё равно выбирается по содержимому, а не по имени.
    'denied_extensions' => [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps',
        'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com', 'msi', 'dll', 'scr',
        'jar', 'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'htaccess', 'htpasswd', 'ini',
    ],

    # Запасной URL, если в коллекции нет файла (можно задать и в коллекции).
    'fallback_url' => null,
];
