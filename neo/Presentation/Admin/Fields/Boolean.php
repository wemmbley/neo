<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Neo\Network\Http\Request;

/** Переключатель да/нет. */
final class Boolean extends Field
{
    public string $view = 'admin::fields.boolean';

    protected function configure(): void
    {
        $this->type = 'boolean';
        $this->renderer = 'AdminBadge';
        $this->searchable = false;
    }

    public function raw(Request $request): mixed
    {
        return $request->input($this->name, '0');
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        $value = in_array($raw, [true, 1, '1', 'true', 'on', 'yes'], true);

        return $this->fillUsing !== null ? ($this->fillUsing)($value, $request) : $value;
    }

    public function toForm(mixed $value): mixed
    {
        return in_array($value, [true, 1, '1'], true) || ($value === null && $this->default === true);
    }
}
