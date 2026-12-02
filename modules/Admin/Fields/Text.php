<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

/** Однострочный текст. ->type('email') меняет тип input'а. */
class Text extends Field
{
    public string $view = 'admin::Fields.Text';
    public string $inputType = 'text';

    public function type(string $inputType): static
    {
        $this->inputType = $inputType;

        return $this;
    }
}
