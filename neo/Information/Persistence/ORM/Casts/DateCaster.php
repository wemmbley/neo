<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\ORM\Casts;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Даты моделей. По умолчанию 'datetime' / 'date' дают нативные DateTime / DateTimeImmutable.
 * Chronos (Neo\Information\Datetime\Chronos) не является DateTimeInterface, поэтому он подключается явно:
 * свойство типа Chronos или `#[Cast('chronos')]`. MUTABLE / IMMUTABLE оставлены как точка подмены:
 * класс по этим именам должен реализовывать DateTimeInterface, иначе берутся нативные.
 */
final class DateCaster
{
    public const MUTABLE = 'Neo\\Support\\Chronos';
    public const IMMUTABLE = 'Neo\\Support\\ChronosImmutable';

    /** Имя класса Chronos ядра. */
    public const CHRONOS = \Neo\Information\Datetime\Chronos::class;

    public const FORMAT = 'Y-m-d H:i:s';

    /** @param class-string<DateTimeInterface>|null $class */
    public static function make(mixed $value, bool $immutable, ?string $class = null, bool $dateOnly = false): DateTimeInterface
    {
        if ($class === null || !is_a($class, DateTimeInterface::class, true) || (new \ReflectionClass($class))->isInterface()) {
            $class = self::resolve($immutable ? self::IMMUTABLE : self::MUTABLE, $immutable);
        }

        if ($value instanceof DateTimeInterface) {
            # Момент сохраняется: приводим к поясу приложения, иначе «настенное» время чужого пояса потеряет смещение.
            $value = DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                ->format(self::FORMAT);
        }

        $string = is_int($value) || (is_string($value) && ctype_digit($value)) ? '@' . $value : (string) $value;

        $date = method_exists($class, 'parse') ? $class::parse($string) : new $class($string);

        return $dateOnly ? $date->setTime(0, 0) : $date;
    }

    private static function resolve(string $preferred, bool $immutable): string
    {
        return class_exists($preferred) && is_a($preferred, DateTimeInterface::class, true) ? $preferred : ($immutable ? DateTimeImmutable::class : DateTime::class);
    }
}
