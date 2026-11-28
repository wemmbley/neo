<?php

declare(strict_types=1);

namespace Neo\Information\Binary;

use Neo\Information\Binary\Exception\BinaryException;

/**
 * Скомпилированная схема Datagram. Два способа получить её:
 *
 *  1. значением: `new BinarySchema($name, $fields, $endian)` (так делает Datagram::schema());
 *  2. классом: наследник переопределяет define() и возвращает Datagram.
 *
 *     final class SampHeader extends BinarySchema
 *     {
 *         public function define(): Datagram
 *         {
 *             return Datagram::create(function (Datagram $d) {
 *                 $d->constant('signature', 'SAMP');
 *                 $d->uint16('port');
 *             });
 *         }
 *     }
 *
 * После создания схема неизменяема.
 */
class BinarySchema
{
    public readonly string $name;

    /** @var list<array<string,mixed>> */
    public readonly array $fields;

    public readonly string $endian;

    /** @param list<array<string,mixed>>|null $fields */
    public function __construct(?string $name = null, ?array $fields = null, ?string $endian = null)
    {
        if ($fields === null) {
            $compiled = $this->define()->schema();
            $fields = $compiled->fields;
            $endian ??= $compiled->endian;
        }

        $endian ??= 'little';

        if (!in_array($endian, ['little', 'big'], true)) {
            throw new BinaryException("Unknown byte order '{$endian}'.");
        }

        $this->name = $name ?? static::class;
        $this->fields = $fields;
        $this->endian = $endian;
    }

    /** Описание схемы для классового варианта. */
    public function define(): Datagram
    {
        throw new BinaryException(static::class . ' must override define() or be created with fields.');
    }

    public function decode(string $packet): array
    {
        return (new BinaryDecoder())->decode($this, $packet);
    }

    public function encode(array $data): string
    {
        return (new BinaryEncoder())->encode($this, $data);
    }

    /**
     * Копия схемы с другим порядком байт по умолчанию. Меняются только поля, где порядок
     * не был задан ни у поля, ни у Datagram::endian(): явный выбор автора схемы сильнее.
     */
    public function withEndian(string $endian): self
    {
        if (!in_array($endian, ['little', 'big'], true)) {
            throw new BinaryException("Unknown byte order '{$endian}'.");
        }

        return new self($this->name, self::remap($this->fields, $endian), $endian);
    }

    /**
     * @param list<array<string,mixed>> $fields
     * @return list<array<string,mixed>>
     */
    private static function remap(array $fields, string $endian): array
    {
        foreach ($fields as $i => $field) {
            if (($field['inherit'] ?? false) === true) {
                $field['endian'] = $endian;
            }

            if (isset($field['fields'])) {
                $field['fields'] = self::remap($field['fields'], $endian);
            }

            if (isset($field['cases'])) {
                foreach ($field['cases'] as $key => $branch) {
                    $field['cases'][$key] = self::remap($branch, $endian);
                }
            }

            if (isset($field['default']) && is_array($field['default'])) {
                $field['default'] = self::remap($field['default'], $endian);
            }

            $fields[$i] = $field;
        }

        return $fields;
    }
}
