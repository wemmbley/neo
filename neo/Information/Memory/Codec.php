<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

use Neo\Information\Memory\Exceptions\MemoryException;
use Throwable;

/**
 * Формат значений в демоне (и в Redis): первый байт — тип, дальше полезная нагрузка.
 *
 *   s  строка как есть          i  целое (десятичный текст)     d  float (десятичный текст)
 *   b  bool (0/1)               n  null                          o  serialize() для массивов и объектов
 *
 * Демон НИКОГДА не десериализует значения: он хранит байты и умеет только складывать числа
 * (теги i и d). Поэтому злоумышленник с доступом к сокету не получает object injection на стороне демона.
 */
final class Codec
{
    public static function encode(mixed $value): string
    {
        if (is_string($value)) {
            return 's' . $value;
        }

        if (is_int($value)) {
            return 'i' . $value;
        }

        if (is_float($value) && is_finite($value)) {
            return 'd' . sprintf('%.17G', $value);
        }

        if (is_bool($value)) {
            return $value ? 'b1' : 'b0';
        }

        if ($value === null) {
            return 'n';
        }

        try {
            return 'o' . serialize($value);
        } catch (Throwable $e) {
            throw new MemoryException('Значение нельзя сериализовать: ' . $e->getMessage(), 0, $e);
        }
    }

    public static function decode(string $raw): mixed
    {
        if ($raw === '') {
            throw new MemoryException('Пустое значение в Memory: формат повреждён.');
        }

        $payload = substr($raw, 1);

        return match ($raw[0]) {
            's' => $payload,
            'i' => (int) $payload,
            'd' => (float) $payload,
            'b' => $payload === '1',
            'n' => null,
            'o' => self::unserialize($payload),
            default => throw new MemoryException('Неизвестный тип значения в Memory: «' . bin2hex($raw[0]) . '».'),
        };
    }

    /**
     * Сложить закодированное число с дельтой. null — значение не числовое.
     * Результат кодируется так же: int при переполнении переходит во float, как в PHP.
     */
    public static function add(string $raw, string $delta): ?string
    {
        $a = self::number($raw);
        $b = self::number($delta);

        if ($a === null || $b === null) {
            return null;
        }

        return self::encode($a + $b);
    }

    public static function number(string $raw): int|float|null
    {
        if ($raw === '') {
            return null;
        }

        return match ($raw[0]) {
            'i' => (int) substr($raw, 1),
            'd' => (float) substr($raw, 1),
            default => null,
        };
    }

    private static function unserialize(string $payload): mixed
    {
        $value = @unserialize($payload);

        if ($value === false && $payload !== 'b:0;') {
            throw new MemoryException('Не удалось десериализовать значение из Memory.');
        }

        return $value;
    }
}
