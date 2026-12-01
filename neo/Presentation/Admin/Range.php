<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

use Closure;
use InvalidArgumentException;

/**
 * Один вариант выборки периода (переключатель на дашборде): ключ, подпись и границы.
 *
 *     Range::today();  Range::yesterday();  Range::days(7);  Range::months(6, 'Полгода');  Range::years(1)->default();  Range::all();
 *     Range::make('quarter', 'Квартал', fn (): array => [date('Y-m-d', strtotime('first day of -2 months')) . ' 00:00:00', date('Y-m-d H:i:s')]);
 *
 * В Dashboard::ranges() можно вернуть и короткую запись `'6m' => 'Полгода'`: ключ разбирается тем же Range::parse():
 * today, yesterday, all, Nd (дни), Nw (недели), Nm (месяцы), Ny (годы).
 */
final class Range
{
    /** Начало «всего времени». */
    public const EPOCH = '1970-01-01 00:00:00';

    /** @param Closure(): array{0: string, 1: string} $resolver возвращает [от, до] в формате Y-m-d H:i:s */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        private readonly Closure $resolver,
        public readonly bool $default = false,
    ) {}

    /** Период, выбранный при открытии дашборда (иначе первый в списке). */
    public function default(): self
    {
        return new self($this->key, $this->label, $this->resolver, true);
    }

    /** @param Closure(): array{0: string, 1: string} $resolver */
    public static function make(string $key, string $label, Closure $resolver): self
    {
        return new self($key, UI::text($label), $resolver);
    }

    public static function today(?string $label = null): self
    {
        return new self('today', UI::text($label ?? (string) __('admin::ui.range.today')), static fn (): array => [date('Y-m-d 00:00:00'), date('Y-m-d H:i:s')]);
    }

    public static function yesterday(?string $label = null): self
    {
        return new self('yesterday', UI::text($label ?? (string) __('admin::ui.range.yesterday')), static fn (): array => [date('Y-m-d 00:00:00', strtotime('-1 day')), date('Y-m-d 00:00:00')]);
    }

    public static function days(int $n, ?string $label = null): self
    {
        return self::sliding($n . 'd', $n, 'day', $label !== null ? UI::text($label) : self::unit($n, 'day'));
    }

    public static function weeks(int $n, ?string $label = null): self
    {
        return self::sliding($n . 'w', $n, 'week', $label !== null ? UI::text($label) : self::unit($n, 'week'));
    }

    public static function months(int $n, ?string $label = null): self
    {
        return self::sliding($n . 'm', $n, 'month', $label !== null ? UI::text($label) : self::unit($n, 'month'));
    }

    public static function years(int $n, ?string $label = null): self
    {
        return self::sliding($n . 'y', $n, 'year', $label !== null ? UI::text($label) : self::unit($n, 'year'));
    }

    public static function all(?string $label = null): self
    {
        return new self('all', UI::text($label ?? (string) __('admin::ui.range.all')), static fn (): array => [self::EPOCH, date('Y-m-d H:i:s')]);
    }

    /** Короткая запись ключа: `'6m'`, `'30d'`, `'all'`... Подпись по умолчанию строится из ключа. */
    public static function parse(string $key, ?string $label = null): self
    {
        $range = match (true) {
            $key === 'today' => self::today(...),
            $key === 'yesterday' => self::yesterday(...),
            $key === 'all' => self::all(...),
            (bool) preg_match('/^(\d+)([dwmy])$/', $key, $m) => static fn (?string $l = null): self => match ($m[2]) {
                'd' => self::days((int) $m[1], $l),
                'w' => self::weeks((int) $m[1], $l),
                'm' => self::months((int) $m[1], $l),
                'y' => self::years((int) $m[1], $l),
            },
            default => throw new InvalidArgumentException("Неизвестный период «{$key}»: today, yesterday, all, Nd, Nw, Nm, Ny или Range::make()."),
        };

        return $label === null ? $range() : $range($label);
    }

    /** @return array{0: string, 1: string} */
    public function bounds(): array
    {
        return ($this->resolver)();
    }

    private static function sliding(string $key, int $n, string $unit, string $label): self
    {
        $n = max(1, $n);

        return new self($key, $label, static fn (): array => [date('Y-m-d H:i:s', strtotime("-{$n} {$unit}")), date('Y-m-d H:i:s')]);
    }

    /** «7 дней» / «7 days»: формы слова берутся из переводов (admin::ui.range.day: «день|дня|дней»). */
    private static function unit(int $n, string $key): string
    {
        $forms = explode('|', (string) __('admin::ui.range.' . $key));
        $abs = abs($n) % 100;
        $last = $abs % 10;

        $index = count($forms) < 3
            ? ($n === 1 ? 0 : 1)
            : ($abs > 10 && $abs < 20 ? 2 : ($last === 1 ? 0 : ($last >= 2 && $last <= 4 ? 1 : 2)));

        return $n . ' ' . ($forms[$index] ?? $forms[0]);
    }
}
