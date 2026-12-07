<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Modules\Admin\Fields\Field;

/**
 * Кнопки внутри панели (например, «Черновик» и «Опубликовать» в панели «Публикация» сайдбара).
 * Каждая: ['label' => текст или ключ перевода, 'value' => что придёт как $action, 'icon' => класс иконки,
 * 'primary' => bool]; с 'href' вместо 'value' это ссылка в новой вкладке («Открыть страницу»). Значений не хранит. Список обычно даёт Resource::formActions().
 */
final class ActionButtons extends Field
{
    public string $view = 'cms::Fields.ActionButtons';

    /** @var list<array{label: string, value?: string, href?: string, icon?: string, primary?: bool}> */
    public array $buttons = [];

    protected function configure(): void
    {
        $this->onIndex = $this->onDetail = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->saveUsing = static function (): void {};
    }

    /** @param list<array{label: string, value?: string, href?: string, icon?: string, primary?: bool}> $buttons */
    public function buttons(array $buttons): static
    {
        $this->buttons = $buttons;

        return $this;
    }
}
