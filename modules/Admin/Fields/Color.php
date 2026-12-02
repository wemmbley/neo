<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

final class Color extends Field
{
    public string $view = 'admin::Fields.Color';

    protected function configure(): void
    {
        $this->renderer = 'AdminSwatch';
        $this->rules = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
    }

    public function toForm(mixed $value): mixed
    {
        return $value ?: ($this->default ?? '#000000');
    }
}
