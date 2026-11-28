<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Support;

use CURLFile;
use CURLStringFile;
use InvalidArgumentException;

/**
 * Тело multipart/form-data: текстовые поля и файлы. Границу (boundary) и заголовок Content-Type
 * создаёт сам cURL, поэтому вручную задавать Content-Type для такого запроса не нужно.
 */
final class MultipartBody
{
    /**
     * @param array<string, string>                                                              $fields Плоские поля (`a[b]` для вложенных).
     * @param list<array{name: string, contents: ?string, path: ?string, filename: ?string, mime: ?string}> $files
     */
    public function __construct(
        public readonly array $fields = [],
        public readonly array $files = [],
    ) {}

    /** @param array<array-key, mixed> $data */
    public static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';

            if (is_array($value)) {
                $out += self::flatten($value, $name);
            } elseif ($value !== null) {
                $out[$name] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }
        }

        return $out;
    }

    /** @return array<string, string|CURLFile|CURLStringFile> Значение для CURLOPT_POSTFIELDS. */
    public function toCurlFields(): array
    {
        $post = $this->fields;

        foreach ($this->files as $file) {
            if ($file['path'] !== null) {
                if (!is_file($file['path']) || !is_readable($file['path'])) {
                    throw new InvalidArgumentException('Файл для отправки не найден или не читается: ' . $file['path']);
                }

                $post[$file['name']] = new CURLFile($file['path'], $file['mime'] ?? null, $file['filename'] ?? basename($file['path']));
            } else {
                $post[$file['name']] = new CURLStringFile((string) $file['contents'], $file['filename'] ?? $file['name'], $file['mime'] ?? 'application/octet-stream');
            }
        }

        return $post;
    }
}
