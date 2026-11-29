<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

/** Картинка: то же, что File, но с миниатюрой в таблице и кадрированием в дропзоне. */
final class Image extends File
{
    public string $accept = 'image/*';

    protected function configure(): void
    {
        parent::configure();
        $this->renderer = 'AdminThumb';
    }
}
