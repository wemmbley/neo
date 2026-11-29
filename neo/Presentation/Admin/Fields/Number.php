<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Neo\Network\Http\Request;

final class Number extends Field
{
    public string $view = 'admin::fields.number';
    public ?string $step = null;

    protected function configure(): void
    {
        $this->type = 'number';
    }

    public function step(string $step): static
    {
        $this->step = $step;

        return $this;
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return str_contains((string) $raw, '.') ? (float) $raw : (int) $raw;
    }
}
