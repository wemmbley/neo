<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Support;

/**
 * Front matter в начале markdown-файла:
 *
 *     ---
 *     title: "Заголовок"
 *     icon: fa fa-book
 *     tags: [a, b]
 *     ---
 *
 * Разбирается небольшое подмножество YAML: `ключ: значение` (двоеточие можно опустить), строки в кавычках
 * и без, числа, true/false/null, списки `[a, b]` и списки столбиком (`- a`). Комментарии `#` пропускаются.
 * Файл без front matter возвращается как есть.
 */
final class FrontMatter
{
    /**
     * @return array{0: array<string, mixed>, 1: string} [метаданные, markdown без front matter]
     */
    public static function split(string $source): array
    {
        $source = preg_replace('~^\xEF\xBB\xBF~', '', $source) ?? $source;

        if (preg_match('~\A---[ \t]*\r?\n~', $source) !== 1) {
            return [[], $source];
        }

        if (preg_match('~\A---[ \t]*\r?\n(.*?)\r?\n(?:---|\.\.\.)[ \t]*(?:\r?\n|\z)~s', $source, $m) !== 1) {
            // `---` без закрывающей пары: это разделитель, а не front matter.
            return [[], $source];
        }

        return [self::parse($m[1]), substr($source, strlen($m[0]))];
    }

    /**
     * @return array<string, mixed>
     */
    public static function parse(string $block): array
    {
        $meta = [];
        $listKey = null;

        foreach (preg_split('~\r\n|\n|\r~', $block) ?: [] as $line) {
            if (trim($line) === '' || ltrim($line)[0] === '#') {
                continue;
            }

            if ($listKey !== null && preg_match('~^\s*-\s+(.*)$~', $line, $m) === 1) {
                $meta[$listKey][] = self::scalar($m[1]);

                continue;
            }

            $listKey = null;

            if (preg_match('~^([A-Za-z_][\w.-]*)(?:[ \t]*:[ \t]*|[ \t]+)(.*)$~', $line, $m) === 1) {
                $value = trim($m[2]);

                if ($value === '') {
                    // `ключ:` без значения: дальше может идти список столбиком.
                    $meta[$m[1]] = [];
                    $listKey = $m[1];

                    continue;
                }

                $meta[$m[1]] = self::value($value);
            } elseif (preg_match('~^([A-Za-z_][\w.-]*)[ \t]*:?[ \t]*$~', $line, $m) === 1) {
                $meta[$m[1]] = [];
                $listKey = $m[1];
            }
        }

        // Ключ без значения и без списка под ним: пустая строка, а не пустой массив.
        foreach ($meta as $key => $value) {
            if ($value === []) {
                $meta[$key] = '';
            }
        }

        return $meta;
    }

    private static function value(string $value): mixed
    {
        if ($value === '') {
            return [];
        }

        if ($value[0] === '[' && str_ends_with($value, ']')) {
            $inner = trim(substr($value, 1, -1));

            return $inner === '' ? [] : array_map(self::scalar(...), self::split_list($inner));
        }

        return self::scalar($value);
    }

    private static function scalar(string $value): mixed
    {
        $value = trim($value);

        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && str_ends_with($value, $value[0])) {
            $inner = substr($value, 1, -1);

            return $value[0] === '"'
                ? strtr($inner, ['\\"' => '"', '\\\\' => '\\', '\\n' => "\n"])
                : str_replace("''", "'", $inner);
        }

        // Комментарий в конце значения без кавычек.
        $value = trim((string) preg_replace('~\s+#.*$~', '', $value));

        return match (strtolower($value)) {
            'true', 'yes' => true,
            'false', 'no' => false,
            'null', '~' => null,
            default => preg_match('~^-?\d+$~', $value) === 1
                ? (int) $value
                : (preg_match('~^-?\d*\.\d+$~', $value) === 1 ? (float) $value : $value),
        };
    }

    /**
     * Делит `a, "b, c", d` по запятым вне кавычек.
     *
     * @return list<string>
     */
    private static function split_list(string $inner): array
    {
        $items = [];
        $current = '';
        $quote = '';

        for ($i = 0, $n = strlen($inner); $i < $n; $i++) {
            $c = $inner[$i];

            if ($quote !== '') {
                $current .= $c;
                $quote = $c === $quote ? '' : $quote;
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
                $current .= $c;
            } elseif ($c === ',') {
                $items[] = $current;
                $current = '';
            } else {
                $current .= $c;
            }
        }

        $items[] = $current;

        return $items;
    }
}
