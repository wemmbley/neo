<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

/** Дата и время (YYYY-MM-DD HH:mm). */
final class DateTime extends Date
{
    public string $component = 'DateTimePicker';

    public function toForm(mixed $value): mixed
    {
        return $value === null ? '' : substr((string) $value, 0, 16);
    }
}
