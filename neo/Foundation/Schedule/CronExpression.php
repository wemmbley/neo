<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Разбор cron-выражения из пяти полей: минута час день-месяца месяц день-недели.
 *
 * Поддерживается: `*`, числа, списки `1,15`, диапазоны `1-5`, шаги вида «звёздочка, слэш, N» (каждые N) и «0-30, слэш, 10»,
 * названия месяцев (JAN) и дней (MON), воскресенье как 0 или 7.
 * Если заданы и день месяца, и день недели, достаточно совпадения любого из них (как в классическом cron).
 */
final class CronExpression
{
    private const array MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const array DAYS = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

    /** @var array<string, array{0: array<int, true>, 1: array<int, true>, 2: array<int, true>, 3: array<int, true>, 4: array<int, true>, 5: bool, 6: bool}> */
    private static array $cache = [];

    public static function isDue(string $expression, DateTimeInterface $now): bool
    {
        [$minutes, $hours, $days, $months, $weekdays, $anyDay, $anyWeekday] = self::parse($expression);

        if (!isset($minutes[(int) $now->format('i')], $hours[(int) $now->format('G')], $months[(int) $now->format('n')])) {
            return false;
        }

        $dayMatch = isset($days[(int) $now->format('j')]);
        $weekdayMatch = isset($weekdays[(int) $now->format('w')]);

        if (!$anyDay && !$anyWeekday) {
            return $dayMatch || $weekdayMatch;
        }

        return $dayMatch && $weekdayMatch;
    }

    /** Ближайший момент строго после $from, когда выражение сработает (ищет до 5 лет вперёд). */
    public static function nextRun(string $expression, DateTimeImmutable $from): ?DateTimeImmutable
    {
        self::parse($expression);

        $time = $from->setTime((int) $from->format('G'), (int) $from->format('i'), 0)->modify('+1 minute');
        $limit = $time->modify('+5 years');
        [, $hours, , $months] = self::parse($expression);

        while ($time < $limit) {
            if (!isset($months[(int) $time->format('n')])) {
                $time = $time->modify('first day of next month')->setTime(0, 0);

                continue;
            }

            if (!isset($hours[(int) $time->format('G')])) {
                $next = $time->modify('+1 hour');
                $time = $next->setTime((int) $next->format('G'), 0);

                continue;
            }

            if (self::isDue($expression, $time)) {
                return $time;
            }

            $time = $time->modify('+1 minute');
        }

        return null;
    }

    /** Бросает InvalidArgumentException с понятным текстом, если выражение некорректно. */
    public static function validate(string $expression): void
    {
        self::parse($expression);
    }

    public static function isValid(string $expression): bool
    {
        try {
            self::parse($expression);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @return array{0: array<int, true>, 1: array<int, true>, 2: array<int, true>, 3: array<int, true>, 4: array<int, true>, 5: bool, 6: bool}
     */
    private static function parse(string $expression): array
    {
        if (isset(self::$cache[$expression])) {
            return self::$cache[$expression];
        }

        $fields = preg_split('/\s+/', trim($expression)) ?: [];

        if (count($fields) !== 5) {
            throw new InvalidArgumentException("Cron-выражение «{$expression}» должно состоять из 5 полей.");
        }

        $weekdays = self::field($fields[4], 0, 7, self::DAYS);

        if (isset($weekdays[7])) {
            $weekdays[0] = true;
            unset($weekdays[7]);
        }

        return self::$cache[$expression] = [
            self::field($fields[0], 0, 59),
            self::field($fields[1], 0, 23),
            self::field($fields[2], 1, 31),
            self::field($fields[3], 1, 12, self::MONTHS),
            $weekdays,
            $fields[2] === '*' || str_starts_with($fields[2], '*/'),
            $fields[4] === '*' || str_starts_with($fields[4], '*/'),
        ];
    }

    /**
     * @param array<string, int> $names
     *
     * @return array<int, true>
     */
    private static function field(string $field, int $min, int $max, array $names = []): array
    {
        $values = [];

        foreach (explode(',', strtolower($field)) as $part) {
            $step = 1;

            if (str_contains($part, '/')) {
                [$part, $stepText] = explode('/', $part, 2);

                if (!ctype_digit($stepText) || (int) $stepText < 1) {
                    throw new InvalidArgumentException("Некорректный шаг «/{$stepText}» в cron-поле «{$field}».");
                }

                $step = (int) $stepText;
            }

            if ($part === '*') {
                [$from, $to] = [$min, $max];
            } elseif (str_contains($part, '-')) {
                [$a, $b] = explode('-', $part, 2);
                [$from, $to] = [self::number($a, $names, $field), self::number($b, $names, $field)];
            } else {
                $from = self::number($part, $names, $field);
                $to = $step > 1 ? $max : $from;
            }

            if ($from < $min || $to > $max || $from > $to) {
                throw new InvalidArgumentException("Значение вне диапазона {$min}-{$max} в cron-поле «{$field}».");
            }

            for ($i = $from; $i <= $to; $i += $step) {
                $values[$i] = true;
            }
        }

        return $values;
    }

    /** @param array<string, int> $names */
    private static function number(string $text, array $names, string $field): int
    {
        if (isset($names[$text])) {
            return $names[$text];
        }

        if (!ctype_digit($text)) {
            throw new InvalidArgumentException("Некорректное значение «{$text}» в cron-поле «{$field}».");
        }

        return (int) $text;
    }
}
