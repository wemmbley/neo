<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

/**
 * Простой выбор из заданного списка: обычный <select> без поиска и без запросов. Подходит там, где Select с его
 * компонентом не работает, например внутри строк Repeater.
 *
 *     Choice::make('Target', 'target')->options(['_self' => 'В этой вкладке', '_blank' => 'В новой']);
 */
final class Choice extends Field
{
    public string $view = 'admin::Fields.Choice';

    /** @var array<string, string> значение => подпись (или ключ перевода) */
    public array $choices = [];

    protected function configure(): void
    {
        $this->rules = [function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value !== null && $value !== '' && !array_key_exists((string) $value, $this->choices)) {
                $fail((string) __('admin::ui.validation.error'));
            }
        }];
    }

    /** @param array<string|int, string> $choices */
    public function options(array $choices): static
    {
        $this->choices = [];

        foreach ($choices as $value => $label) {
            $this->choices[(string) $value] = (string) $label;
        }

        return $this;
    }
}
