<?php

declare(strict_types=1);

namespace Modules\Admin\Csv;

use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\Field;
use Modules\Admin\Fields\File;
use Modules\Admin\Fields\Image;
use Modules\Admin\Fields\Password;
use Modules\Admin\Fields\Repeater;
use Modules\Admin\Fields\Select;

/**
 * CSV для импорта и экспорта ресурсов админки.
 *
 * Формат: UTF-8 с BOM (Excel открывает кириллицу), разделитель «;» при экспорте, при импорте угадывается («,» «;» таб).
 * Первая колонка: ключ записи; остальные: поля ресурса по имени. Файлы, пароли и повторители не выгружаются:
 * их нельзя безопасно представить одной ячейкой. Значения-массивы пишутся JSON-ом.
 */
final class CsvPorter
{
    private const DELIMITER = ';';

    /**
     * Поля, пригодные для CSV: данные из колонок, без файлов, паролей и повторителей.
     *
     * @param list<Field> $leaves
     * @return list<Field>
     */
    public static function fields(array $leaves): array
    {
        $out = [];
        $seen = [];

        foreach ($leaves as $field) {
            if (!$field instanceof Field || $field instanceof Password || $field instanceof File || $field instanceof Image || $field instanceof Repeater) {
                continue;
            }

            # Служебные поля интерфейса (превью поисковой выдачи, кнопки, боковые блоки) данных не несут.
            if ($field->virtual || str_contains($field::class, 'SeoPreview') || str_contains($field::class, 'ActionButtons') || str_contains($field::class, '\\Aside') || $field->name === '' || isset($seen[$field->name]) || (!$field->onForm && !$field->onIndex)) {
                continue;
            }

            $seen[$field->name] = true;
            $out[] = $field;
        }

        return $out;
    }

    /**
     * @param list<Field>                                   $fields
     * @param iterable<object>                              $records
     * @param callable(object): array<string, mixed>        $values значения записи по колонкам
     */
    public static function export(string $key, array $fields, iterable $records, callable $values): string
    {
        $header = [$key];

        foreach ($fields as $field) {
            $field->name !== $key && $header[] = $field->name;
        }

        $out = "\xEF\xBB\xBF" . self::line($header);

        foreach ($records as $record) {
            $data = $values($record);
            $row = [];

            foreach ($header as $column) {
                $row[] = self::cell($data[$column] ?? null);
            }

            $out .= self::line($row);
        }

        return $out;
    }

    /**
     * @return array{header: list<string>, rows: list<array{line: int, data: array<string, string>}>}
     */
    public static function parse(string $content, int $maxRows = 5000): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $first = strtok($content, "\n") ?: '';
        $delimiter = self::DELIMITER;
        $best = -1;

        foreach ([';', ',', "\t"] as $candidate) {
            $count = substr_count($first, $candidate);

            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $header = [];
        $rows = [];
        $line = 0;

        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($cells === [null] || $cells === []) {
                continue;   // пустая строка
            }

            if ($header === []) {
                $header = array_map(static fn (?string $c): string => trim((string) $c), $cells);

                continue;
            }

            if (count($rows) >= $maxRows) {
                break;
            }

            $data = [];

            foreach ($header as $i => $column) {
                $column !== '' && $data[$column] = (string) ($cells[$i] ?? '');
            }

            $rows[] = ['line' => $line, 'data' => $data];
        }

        fclose($stream);

        return ['header' => array_values(array_filter($header, static fn (string $c): bool => $c !== '')), 'rows' => $rows];
    }

    /** Ячейка файла → значение для формы поля. */
    public static function raw(Field $field, string $value): mixed
    {
        $value = trim($value);

        if ($field instanceof Boolean) {
            return in_array(mb_strtolower($value), ['1', 'true', 'yes', 'y', 'да', 'on'], true) ? '1' : '0';
        }

        if ($field instanceof Select && $field->multiple || str_starts_with($value, '[') || str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                return $decoded;
            }

            return $field instanceof Select && $field->multiple ? array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== '')) : $value;
        }

        return $value === '' ? null : $value;
    }

    private static function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => self::guard((string) $value),
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    /** Защита от CSV-инъекции: ячейка, начинающаяся с = + - @, выгружается с апострофом, чтобы Excel не исполнил формулу. */
    private static function guard(string $value): string
    {
        return $value !== '' && strpbrk($value[0], "=+@") !== false ? "'" . $value : $value;
    }

    /** @param list<string> $cells */
    private static function line(array $cells): string
    {
        $out = [];

        foreach ($cells as $cell) {
            $out[] = preg_match('/[";\r\n,]/', $cell) === 1 ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
        }

        return implode(self::DELIMITER, $out) . "\r\n";
    }
}
