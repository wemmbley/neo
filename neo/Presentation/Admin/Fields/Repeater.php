<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Closure;
use InvalidArgumentException;
use Neo\Information\Validator\Validator;
use Neo\Network\Http\Request;

/**
 * Повторяющиеся строки. В колонке лежит JSON-список объектов.
 *
 *     Repeater::make('Items')->fields([Text::make('Title')->rules('required'), Number::make('Qty')]);
 *
 * Внутри поддерживаются Text, Textarea, Number, Boolean и Color.
 */
final class Repeater extends Field
{
    public string $view = 'admin::fields.repeater';

    /** @var list<Field> */
    private array $children = [];

    protected function configure(): void
    {
        $this->onIndex = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->rules = [function (string $attribute, mixed $value, Closure $fail): void {
            foreach ((array) $value as $i => $row) {
                $rules = [];
                foreach ($this->children as $child) {
                    $rules[$child->name] = $child->rulesFor(true);
                }

                $validator = Validator::make((array) $row, $rules);

                if ($validator->fails()) {
                    $first = array_values($validator->errors())[0] ?? [];
                    $fail((string) __('admin::ui.validation.row', ['n' => $i + 1, 'message' => is_array($first) ? ($first[0] ?? __('admin::ui.validation.error')) : $first]));

                    return;
                }
            }
        }];
    }

    /** @param list<Field> $fields */
    public function fields(array $fields): static
    {
        foreach ($fields as $field) {
            if (!$field instanceof Text && !$field instanceof Number && !$field instanceof Boolean && !$field instanceof Color) {
                throw new InvalidArgumentException("Repeater «{$this->name}»: поле «{$field->name}» (" . $field::class . ") внутри повторителя не поддерживается.");
            }
        }

        $this->children = $fields;

        return $this;
    }

    /** @return list<Field> */
    public function children(): array
    {
        return $this->children;
    }

    /** Пустая строка с значениями по умолчанию (для кнопки «добавить»). */
    public function blank(): array
    {
        $row = [];

        foreach ($this->children as $child) {
            $row[$child->name] = $child->toForm(null);
        }

        return $row;
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        $rows = [];

        foreach (is_array($raw) ? $raw : [] as $row) {
            $row = (array) $row;
            $item = [];

            foreach ($this->children as $child) {
                $value = $child->fromInput($row[$child->name] ?? ($child instanceof Boolean ? '0' : null), $request);
                $item[$child->name] = $value === Field::SKIP ? null : $value;
            }

            $rows[] = $item;
        }

        return json_encode($rows, JSON_UNESCAPED_UNICODE);
    }

    public function toForm(mixed $value): mixed
    {
        $rows = is_string($value) ? json_decode($value, true) : $value;
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $item = [];
            foreach ($this->children as $child) {
                $item[$child->name] = $child->toForm($row[$child->name] ?? null);
            }
            $out[] = $item;
        }

        return $out;
    }
}
