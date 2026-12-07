<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

/** Вкладка формы; подряд идущие Tab образуют один переключатель (на Compilers, без перезагрузки). */
final class Tab extends Group
{
    /** Готовый HTML значка перед названием (например, svg флага языка); null: без значка. Разметку отдаёт доверенный код. */
    public ?string $icon = null;

    /** Строка переключателя: 1 основная, 2 вторая линия под основной (языки переводов, как в OpenCart). Активна всегда одна вкладка на весь набор. */
    public int $row = 1;

    public function row(int $row): static
    {
        $this->row = max(1, $row);

        return $this;
    }

    public function icon(?string $html): static
    {
        $this->icon = $html;

        return $this;
    }
}
