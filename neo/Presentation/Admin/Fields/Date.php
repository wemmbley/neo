<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

/** Дата (YYYY-MM-DD) с календарём. */
class Date extends Field
{
    public string $view = 'admin::fields.date';
    public string $component = 'DatePicker';

    protected function configure(): void
    {
        $this->type = 'date';
    }

    public function assets(): array
    {
        return ['wex-datepicker'];
    }

    public function fromInput(mixed $raw, \Neo\Network\Http\Request $request): mixed
    {
        $raw = $raw === '' ? null : $raw;

        return $this->fillUsing !== null ? ($this->fillUsing)($raw, $request) : $raw;
    }

    public function toForm(mixed $value): mixed
    {
        return $value === null ? '' : substr((string) $value, 0, 10);
    }
}
