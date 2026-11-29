<?php

declare(strict_types=1);

namespace Neo\Network\Http\Server\Socket;

/**
 * Разбор multipart/form-data для сервера на сокетах (SAPI делает это сам, здесь приходится вручную).
 *
 * Возвращает поля формы и файлы в том же виде, что $_POST и $_FILES. Файлы пишутся во временную папку;
 * вызывающий обязан удалить их после запроса (пути возвращаются третьим элементом).
 */
final class Multipart
{
    /** Потолок частей в одном запросе, как max_input_vars у PHP: защита от раздувания памяти. */
    private const int MAX_PARTS = 1000;

    /** Достаёт boundary из заголовка Content-Type, либо null. */
    public static function boundary(string $contentType): ?string
    {
        if (preg_match('/boundary=(?:"([^"]+)"|([^;\s]+))/i', $contentType, $m) !== 1) {
            return null;
        }

        $boundary = $m[1] !== '' ? $m[1] : ($m[2] ?? '');

        return $boundary === '' || strlen($boundary) > 200 ? null : $boundary;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<string>} [post, files, временные файлы]
     */
    public static function parse(string $body, string $boundary, ?string $tempDir = null): array
    {
        $post = [];
        $files = [];
        $temps = [];
        $tempDir ??= sys_get_temp_dir();

        $parts = explode('--' . $boundary, $body);
        array_shift($parts); # преамбула

        $count = 0;

        foreach ($parts as $part) {
            if (str_starts_with($part, '--')) {
                break; # закрывающий разделитель
            }

            if (++$count > self::MAX_PARTS) {
                break;
            }

            $part = ltrim(substr($part, 0, 2) === "\r\n" ? substr($part, 2) : $part, "\n");
            $split = strpos($part, "\r\n\r\n");

            if ($split === false) {
                continue;
            }

            $rawHeaders = substr($part, 0, $split);
            $content = substr($part, $split + 4);

            if (str_ends_with($content, "\r\n")) {
                $content = substr($content, 0, -2);
            }

            $headers = [];

            foreach (explode("\r\n", $rawHeaders) as $line) {
                $colon = strpos($line, ':');

                if ($colon !== false) {
                    $headers[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
                }
            }

            $disposition = $headers['content-disposition'] ?? '';

            if (preg_match('/\bname="((?:[^"\\\\]|\\\\.)*)"/', $disposition, $nm) !== 1) {
                continue;
            }

            $name = stripcslashes($nm[1]);

            if (preg_match('/\bfilename="((?:[^"\\\\]|\\\\.)*)"/', $disposition, $fm) !== 1) {
                self::assign($post, $name, $content);

                continue;
            }

            $filename = stripcslashes($fm[1]);
            $type = $headers['content-type'] ?? 'application/octet-stream';

            if ($filename === '') {
                self::assignFile($files, $name, ['', '', '', UPLOAD_ERR_NO_FILE, 0]);

                continue;
            }

            $path = @tempnam($tempDir, 'neo');

            if ($path === false || @file_put_contents($path, $content) === false) {
                self::assignFile($files, $name, [$filename, $type, '', UPLOAD_ERR_NO_TMP_DIR, 0]);

                continue;
            }

            $temps[] = $path;
            self::assignFile($files, $name, [$filename, $type, $path, UPLOAD_ERR_OK, strlen($content)]);
        }

        return [$post, $files, $temps];
    }

    /** @param array{0: string, 1: string, 2: string, 3: int, 4: int} $info */
    private static function assignFile(array &$files, string $name, array $info): void
    {
        [$first, $rest] = self::split($name);

        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $i => $property) {
            $files[$first][$property] ??= [];
            $target = &$files[$first][$property];

            if ($rest === []) {
                $target = $info[$i];
                unset($target);

                continue;
            }

            self::set($target, $rest, $info[$i]);
            unset($target);
        }
    }

    private static function assign(array &$target, string $name, string $value): void
    {
        [$first, $rest] = self::split($name);

        if ($rest === []) {
            $target[$first] = $value;

            return;
        }

        $target[$first] ??= [];

        if (!is_array($target[$first])) {
            $target[$first] = [];
        }

        self::set($target[$first], $rest, $value);
    }

    /**
     * «a[b][]» → ['a', ['b', null]]; null = добавить в конец. Пробелы и точки в первом сегменте PHP заменяет на «_».
     *
     * @return array{0: string, 1: list<string|null>}
     */
    private static function split(string $name): array
    {
        $bracket = strpos($name, '[');
        $first = $bracket === false ? $name : substr($name, 0, $bracket);
        $first = str_replace(['.', ' '], '_', $first);
        $rest = [];

        if ($bracket !== false && preg_match_all('/\[([^\]]*)\]/', substr($name, $bracket), $m) > 0) {
            foreach ($m[1] as $key) {
                $rest[] = $key === '' ? null : $key;
            }
        }

        return [$first, $rest];
    }

    /** @param list<string|null> $path */
    private static function set(mixed &$target, array $path, mixed $value): void
    {
        foreach ($path as $key) {
            if (!is_array($target)) {
                $target = [];
            }

            if ($key === null) {
                $target[] = null;
                $key = array_key_last($target);
            }

            $target = &$target[$key];
        }

        $target = $value;
    }
}
