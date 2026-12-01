<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Neo\Network\Http\Request;

/**
 * Галка да/нет.
 *
 *     Boolean::make('Активен');                                       // колонка bool/int
 *     Boolean::make('Подтверждён', 'email_verified_at')->timestamp(); // колонка с датой: галка = «время проставлено»
 *     Boolean::make('Включено')->switch();                            // вид переключателя вместо галки
 *
 * В режиме timestamp() включение пишет текущее время (уже стоящая дата при повторном сохранении не меняется),
 * выключение пишет NULL. Фильтр по такому полю отключён: колонка хранит дату, а не флаг.
 */
final class Boolean extends Field
{
    public string $view = 'admin::fields.boolean';

    public bool $asSwitch = false;
    public bool $asTimestamp = false;

    protected function configure(): void
    {
        $this->type = 'boolean';
        $this->renderer = 'AdminBadge';
        $this->searchable = false;
    }

    /** Вид переключателя. */
    public function switch(bool $value = true): static
    {
        $this->asSwitch = $value;

        return $this;
    }

    /** Колонка хранит дату/время: галка проставляет текущее время, снятие стирает его. */
    public function timestamp(bool $value = true): static
    {
        $this->asTimestamp = $value;
        $value && $this->filterable = false;

        return $this;
    }

    public function raw(Request $request): mixed
    {
        return $request->input($this->name, '0');
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        $value = in_array($raw, [true, 1, '1', 'true', 'on', 'yes'], true);

        if ($this->asTimestamp) {
            $value = !$value ? null : (empty($this->original) ? date('Y-m-d H:i:s') : Field::SKIP);
        }

        return $this->fillUsing !== null ? ($this->fillUsing)($value, $request) : $value;
    }

    public function toForm(mixed $value): mixed
    {
        if ($this->asTimestamp) {
            return !empty($value);
        }

        return in_array($value, [true, 1, '1'], true) || ($value === null && $this->default === true);
    }

    public function display(mixed $value, array $row = []): mixed
    {
        $value = $this->asTimestamp ? !empty($value) : $value;

        return parent::display($value, $row);
    }
}
