<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Protocol;

use Neo\Information\Memory\Exceptions\MemoryException;

/**
 * Бинарный протокол клиент ↔ демон. Без сериализации PHP, поэтому демон ничего не десериализует.
 *
 *   кадр     = u32 длина тела (big-endian) + тело
 *   запрос   = u8 код операции + поля
 *   ответ    = u8 статус (0 ok, 1 nil, 2 ошибка) + поля
 *   поле     = u32 длина + байты; длина 0xFFFFFFFF означает nil
 */
final class Frame
{
    public const int NIL = 0xFFFFFFFF;

    public const int OK = 0;
    public const int MISS = 1;
    public const int ERROR = 2;

    /**
     * @param list<string|int|null> $fields
     */
    public static function body(int $code, array $fields = []): string
    {
        $body = chr($code);

        foreach ($fields as $field) {
            if ($field === null) {
                $body .= "\xFF\xFF\xFF\xFF";

                continue;
            }

            $field = (string) $field;
            $body .= pack('N', strlen($field)) . $field;
        }

        return $body;
    }

    public static function wrap(string $body): string
    {
        return pack('N', strlen($body)) . $body;
    }

    /**
     * @param list<string|int|null> $fields
     */
    public static function encode(int $code, array $fields = []): string
    {
        return self::wrap(self::body($code, $fields));
    }

    /**
     * Поля тела после первого байта.
     *
     * @return list<string|null>
     *
     * @throws MemoryException
     */
    public static function fields(string $body): array
    {
        $length = strlen($body);
        $position = 1;
        $fields = [];

        while ($position < $length) {
            if ($position + 4 > $length) {
                throw new MemoryException('Кадр Memory оборван посреди поля.');
            }

            $size = unpack('N', $body, $position)[1];
            $position += 4;

            if ($size === self::NIL) {
                $fields[] = null;

                continue;
            }

            if ($position + $size > $length) {
                throw new MemoryException('Поле кадра Memory длиннее самого кадра.');
            }

            $fields[] = substr($body, $position, $size);
            $position += $size;
        }

        return $fields;
    }
}
