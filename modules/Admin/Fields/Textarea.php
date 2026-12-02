<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

final class Textarea extends Text
{
    public string $view = 'admin::Fields.Textarea';
    public int $rows = 4;

    protected function configure(): void
    {
        $this->renderer = 'AdminTruncate';
    }

    public function rows(int $rows): static
    {
        $this->rows = $rows;

        return $this;
    }
}
