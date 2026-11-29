<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

/** Первичный ключ: в таблице есть, в форме не редактируется. */
final class ID extends Field
{
    public string $view = 'admin::fields.id';

    protected function configure(): void
    {
        $this->type = 'number';
        $this->onForm = false;
        $this->readonly = true;
        $this->searchable = false;
    }

    public static function make(string $label = 'ID', ?string $name = 'id'): static
    {
        return new static($label, $name);
    }

    public function fromInput(mixed $raw, \Neo\Network\Http\Request $request): mixed
    {
        return self::SKIP;
    }
}
