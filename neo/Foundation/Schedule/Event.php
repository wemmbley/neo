<?php

declare(strict_types=1);

namespace Neo\Foundation\Schedule;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Одно запланированное задание и его расписание. Создаётся через Schedule::command() / call() / job() / exec().
 *
 *   $schedule->command('queue:retry all')->hourly();
 *   $schedule->command('notifications:prune --days=30')->dailyAt('03:30')->withoutOverlapping();
 *   $schedule->call(fn () => Cache::flush())->weekdays()->between('9:00', '18:00');
 *
 * Расписание по умолчанию: каждую минуту. Условия комбинируются через И.
 */
final class Event
{
    public const string COMMAND = 'command';
    public const string CALLBACK = 'callback';
    public const string JOB = 'job';
    public const string EXEC = 'exec';

    private string $expression = '* * * * *';

    private ?string $name = null;

    private ?string $timezone = null;

    /** @var list<Closure(): bool> */
    private array $filters = [];

    /** @var list<Closure(): bool> */
    private array $rejects = [];

    /** @var list<string>|null */
    private ?array $environments = null;

    public bool $withoutOverlapping = false;

    public int $overlapTtl = 1440;

    public bool $background = false;

    public ?string $outputPath = null;

    public bool $outputAppend = true;

    /** @var list<Closure> */
    public array $before = [];

    /** @var list<Closure> */
    public array $after = [];

    /** @var list<Closure> */
    public array $onSuccess = [];

    /** @var list<Closure> */
    public array $onFailure = [];

    /**
     * @param string $type    command | callback | job | exec
     * @param mixed  $subject строка команды, Closure или Job
     */
    public function __construct(
        public readonly string $type,
        public readonly mixed $subject,
        /** @var array<string, mixed> */
        public readonly array $options = [],
    ) {}

    // ------------------------------------------------------------------ Расписание

    /** Произвольное cron-выражение из пяти полей. */
    public function cron(string $expression): self
    {
        CronExpression::validate($expression); // бросит исключение, если выражение некорректно
        $this->expression = $expression;

        return $this;
    }

    public function everyMinute(): self
    {
        return $this->cron('* * * * *');
    }

    public function everyTwoMinutes(): self
    {
        return $this->cron('*/2 * * * *');
    }

    public function everyFiveMinutes(): self
    {
        return $this->cron('*/5 * * * *');
    }

    public function everyTenMinutes(): self
    {
        return $this->cron('*/10 * * * *');
    }

    public function everyFifteenMinutes(): self
    {
        return $this->cron('*/15 * * * *');
    }

    public function everyThirtyMinutes(): self
    {
        return $this->cron('*/30 * * * *');
    }

    public function hourly(): self
    {
        return $this->cron('0 * * * *');
    }

    /** Каждый час в N минут: `hourlyAt(17)` = 1:17, 2:17... */
    public function hourlyAt(int $minute): self
    {
        return $this->cron("{$minute} * * * *");
    }

    public function everyTwoHours(): self
    {
        return $this->cron('0 */2 * * *');
    }

    public function everySixHours(): self
    {
        return $this->cron('0 */6 * * *');
    }

    /** Раз в сутки в 00:00. */
    public function daily(): self
    {
        return $this->cron('0 0 * * *');
    }

    /** Раз в сутки в заданное время: `dailyAt('13:30')`. */
    public function dailyAt(string $time): self
    {
        [$hour, $minute] = $this->time($time);

        return $this->cron("{$minute} {$hour} * * *");
    }

    /** Дважды в сутки: `twiceDaily(1, 13)` = 1:00 и 13:00. */
    public function twiceDaily(int $first = 1, int $second = 13): self
    {
        return $this->cron("0 {$first},{$second} * * *");
    }

    /** Раз в неделю: в воскресенье 00:00. */
    public function weekly(): self
    {
        return $this->cron('0 0 * * 0');
    }

    /** Раз в неделю: `weeklyOn(1, '8:00')` = понедельник 08:00 (0 или 7 воскресенье). */
    public function weeklyOn(int $day, string $time = '0:0'): self
    {
        [$hour, $minute] = $this->time($time);

        return $this->cron("{$minute} {$hour} * * {$day}");
    }

    /** Раз в месяц: 1-го числа в 00:00. */
    public function monthly(): self
    {
        return $this->cron('0 0 1 * *');
    }

    /** Раз в месяц: `monthlyOn(15, '09:00')`. */
    public function monthlyOn(int $day = 1, string $time = '0:0'): self
    {
        [$hour, $minute] = $this->time($time);

        return $this->cron("{$minute} {$hour} {$day} * *");
    }

    public function quarterly(): self
    {
        return $this->cron('0 0 1 1-12/3 *');
    }

    public function yearly(): self
    {
        return $this->cron('0 0 1 1 *');
    }

    // ------------------------------------------------------------------ Ограничение по дням

    /** Только в указанные дни недели (0 = воскресенье). */
    public function days(int ...$days): self
    {
        return $this->withField(4, implode(',', $days));
    }

    public function weekdays(): self
    {
        return $this->withField(4, '1-5');
    }

    public function weekends(): self
    {
        return $this->withField(4, '0,6');
    }

    public function mondays(): self
    {
        return $this->days(1);
    }

    public function tuesdays(): self
    {
        return $this->days(2);
    }

    public function wednesdays(): self
    {
        return $this->days(3);
    }

    public function thursdays(): self
    {
        return $this->days(4);
    }

    public function fridays(): self
    {
        return $this->days(5);
    }

    public function saturdays(): self
    {
        return $this->days(6);
    }

    public function sundays(): self
    {
        return $this->days(0);
    }

    // ------------------------------------------------------------------ Условия

    /** Только в окне времени: `between('8:00', '17:30')` (границы включительно, окно может переходить через полночь). */
    public function between(string $from, string $to): self
    {
        return $this->when(fn (): bool => $this->inWindow($from, $to));
    }

    /** Кроме окна времени. */
    public function unlessBetween(string $from, string $to): self
    {
        return $this->skip(fn (): bool => $this->inWindow($from, $to));
    }

    /** Запускать, только если callback вернул true. */
    public function when(Closure|bool $condition): self
    {
        $this->filters[] = $condition instanceof Closure ? $condition : static fn (): bool => $condition;

        return $this;
    }

    /** Пропускать, если callback вернул true. */
    public function skip(Closure|bool $condition): self
    {
        $this->rejects[] = $condition instanceof Closure ? $condition : static fn (): bool => $condition;

        return $this;
    }

    /** Только в указанных окружениях (APP_ENV): `environments('production')`. */
    public function environments(string ...$environments): self
    {
        $this->environments = array_values($environments);

        return $this;
    }

    /** Часовой пояс расписания (по умолчанию schedule.timezone, затем app.timezone). */
    public function timezone(string $timezone): self
    {
        $this->timezone = $timezone;

        return $this;
    }

    // ------------------------------------------------------------------ Поведение

    public function name(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Не запускать новый экземпляр, пока не завершился предыдущий.
     * Блокировка снимается по завершении; если процесс умер, она истечёт через $minutes минут.
     */
    public function withoutOverlapping(int $minutes = 1440): self
    {
        $this->withoutOverlapping = true;
        $this->overlapTtl = max(1, $minutes);

        return $this;
    }

    /** Команда запускается параллельно с остальными заданиями этого прогона. */
    public function runInBackground(): self
    {
        $this->background = true;

        return $this;
    }

    /** Вывод команды дописывается в файл (иначе отбрасывается). */
    public function appendOutputTo(string $path): self
    {
        $this->outputPath = $path;
        $this->outputAppend = true;

        return $this;
    }

    /** Вывод команды перезаписывает файл. */
    public function sendOutputTo(string $path): self
    {
        $this->outputPath = $path;
        $this->outputAppend = false;

        return $this;
    }

    public function before(Closure $callback): self
    {
        $this->before[] = $callback;

        return $this;
    }

    public function after(Closure $callback): self
    {
        $this->after[] = $callback;

        return $this;
    }

    public function onSuccess(Closure $callback): self
    {
        $this->onSuccess[] = $callback;

        return $this;
    }

    public function onFailure(Closure $callback): self
    {
        $this->onFailure[] = $callback;

        return $this;
    }

    // ------------------------------------------------------------------ Для раннера и списка

    public function expression(): string
    {
        return $this->expression;
    }

    /** Имя для логов, блокировок и `schedule:list`. */
    public function description(): string
    {
        if ($this->name !== null) {
            return $this->name;
        }

        return match ($this->type) {
            self::COMMAND, self::EXEC => (string) $this->subject,
            self::JOB => 'job ' . (is_object($this->subject) ? $this->subject::class : (string) $this->subject),
            default => 'callback',
        };
    }

    /** Ключ блокировки: стабилен между запусками, пока не изменилось описание и расписание. */
    public function mutexKey(): string
    {
        return sha1($this->type . '|' . $this->description() . '|' . $this->expression);
    }

    public function isDue(DateTimeImmutable $now, string $environment, string $defaultTimezone): bool
    {
        if ($this->environments !== null && !in_array($environment, $this->environments, true)) {
            return false;
        }

        $local = $now->setTimezone(new DateTimeZone($this->timezone ?? $defaultTimezone));

        if (!CronExpression::isDue($this->expression, $local)) {
            return false;
        }

        foreach ($this->filters as $filter) {
            if (!$filter()) {
                return false;
            }
        }

        foreach ($this->rejects as $reject) {
            if ($reject()) {
                return false;
            }
        }

        return true;
    }

    public function nextRun(DateTimeImmutable $from, string $defaultTimezone): ?DateTimeImmutable
    {
        return CronExpression::nextRun($this->expression, $from->setTimezone(new DateTimeZone($this->timezone ?? $defaultTimezone)));
    }

    // ------------------------------------------------------------------ Внутреннее

    /** Подставляет значение в одно из полей уже заданного выражения (например дни недели). */
    private function withField(int $index, string $value): self
    {
        $fields = explode(' ', $this->expression);
        $fields[$index] = $value;

        return $this->cron(implode(' ', $fields));
    }

    /** @return array{0: int, 1: int} час и минута из строки «8:00» или «08:30» */
    private function time(string $time): array
    {
        $parts = explode(':', $time);

        return [(int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0)];
    }

    private function inWindow(string $from, string $to): bool
    {
        $zone = new DateTimeZone($this->timezone ?? (string) config('schedule.timezone', date_default_timezone_get()));
        $now = new DateTimeImmutable('now', $zone);
        $minutes = (int) $now->format('G') * 60 + (int) $now->format('i');

        [$fh, $fm] = $this->time($from);
        [$th, $tm] = $this->time($to);
        [$start, $end] = [$fh * 60 + $fm, $th * 60 + $tm];

        return $start <= $end
            ? $minutes >= $start && $minutes <= $end
            : $minutes >= $start || $minutes <= $end;
    }
}
