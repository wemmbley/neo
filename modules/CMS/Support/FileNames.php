<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/**
 * Проверка имён файлов и папок для медиабиблиотеки. Расширение файла менять можно (интерфейс предупреждает),
 * но исполняемые расширения запрещены: переименованием в .php файл не должен стать скриптом на сервере.
 */
final class FileNames
{
    /** Расширения, в которые файл переименовать (или с которыми загрузить) нельзя. */
    public const DENIED = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'inc',
        'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp', 'jspx', 'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'dll', 'msi', 'scr', 'htaccess', 'htpasswd',
    ];

    public const MAX = 150;

    /**
     * Имя файла: null, если допустимо, иначе код ошибки (empty, long, chars, dot, denied).
     */
    public static function fileError(string $name): ?string
    {
        $name = trim($name);

        if ($name === '') {
            return 'empty';
        }

        if (mb_strlen($name) > self::MAX) {
            return 'long';
        }

        if (preg_match('/[\x00-\x1f\x7f\/\\\\:*?"<>|]/u', $name) === 1) {
            return 'chars';
        }

        if ($name[0] === '.' || $name === '..' || str_ends_with($name, '.')) {
            return 'dot';
        }

        # Любая часть после точки, а не только последняя: shell.php.jpg на некоторых серверах исполняется как php.
        foreach (array_slice(explode('.', strtolower($name)), 1) as $part) {
            if (in_array($part, self::DENIED, true)) {
                return 'denied';
            }
        }

        return null;
    }

    /** Имя папки: null или код ошибки (empty, long, chars, dot). */
    public static function folderError(string $name): ?string
    {
        $name = trim($name);

        if ($name === '') {
            return 'empty';
        }

        if (mb_strlen($name) > self::MAX) {
            return 'long';
        }

        if (preg_match('/[\x00-\x1f\x7f\/\\\\:*?"<>|]/u', $name) === 1) {
            return 'chars';
        }

        return $name === '.' || $name === '..' || str_ends_with($name, '.') ? 'dot' : null;
    }

    /** @return array{0: string, 1: string} [имя без расширения, расширение в нижнем регистре] */
    public static function split(string $name): array
    {
        $dot = strrpos($name, '.');

        return $dot === false || $dot === 0 ? [$name, ''] : [substr($name, 0, $dot), strtolower(substr($name, $dot + 1))];
    }
}
