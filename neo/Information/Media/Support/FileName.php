<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Media\Exceptions\FileTypeNotAllowed;

/**
 * Безопасное имя файла для хранения.
 *
 * Правила:
 *  - путь, управляющие символы и всё, кроме букв (любого алфавита), цифр, `_`, `-` и пробела в имени, заменяются на `-`;
 *  - точки внутри имени заменяются на `-`: `evil.php.jpg` не должен выполняться «двойным расширением»;
 *  - расширение для известного mime выбирается ПО СОДЕРЖИМОМУ: имя `shell.php` с картинкой внутри станет `shell.png`;
 *  - для неизвестного mime расширение берётся из имени, но не из списка запрещённых.
 */
final class FileName
{
    private const MAX_STEM = 100;

    /**
     * @param list<string> $deniedExtensions
     *
     * @throws FileTypeNotAllowed
     */
    public static function make(string $desired, ?string $mime, array $deniedExtensions = []): string
    {
        $desired = basename(str_replace('\\', '/', $desired));
        $ext = strtolower(pathinfo($desired, PATHINFO_EXTENSION));
        $stem = self::stem(pathinfo($desired, PATHINFO_FILENAME));

        $known = $mime === null ? [] : MimeTypes::extensionsFor($mime);

        if ($known !== []) {
            $ext = in_array($ext, $known, true) ? $ext : $known[0];
        } elseif ($ext !== '') {
            if (in_array($ext, array_map('strtolower', $deniedExtensions), true)) {
                throw FileTypeNotAllowed::extension($ext);
            }

            $ext = preg_match('/^[a-z0-9]{1,10}$/', $ext) === 1 ? $ext : 'bin';
        } else {
            $ext = 'bin';
        }

        return $stem . '.' . $ext;
    }

    /** Имя без расширения, пригодное для показа и хранения (пустого не бывает). */
    public static function stem(string $stem): string
    {
        $stem = preg_replace('/[\x00-\x1F\x7F]/u', '', $stem) ?? '';
        $stem = preg_replace('/[^\p{L}\p{N}_ -]+/u', '-', $stem) ?? '';
        $stem = preg_replace('/[\s-]+/u', '-', $stem) ?? '';
        $stem = trim($stem, '-_');
        $stem = mb_substr($stem, 0, self::MAX_STEM);
        $stem = trim($stem, '-_');

        return $stem === '' ? 'file' : $stem;
    }
}
