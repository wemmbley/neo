<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Closure;
use InvalidArgumentException;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Умный селект (Wex Smart Select).
 *
 *     Select::make('Status')->options(['draft' => 'Черновик', 'live' => 'Опубликован']);
 *     Select::make('Author', 'author_id')->relation(User::class, 'email');          // поиск на сервере
 *     Select::make('Tags')->options([...])->multiple();                              // в колонке JSON-список
 */
final class Select extends Field
{
    public string $view = 'admin::fields.select';
    public bool $multiple = false;

    /** @var array<int|string, string> */
    private array $options = [];

    /** @var class-string<Model>|null */
    private ?string $model = null;
    private string $labelColumn = 'id';

    protected function configure(): void
    {
        $this->rules = [function (string $attribute, mixed $value, Closure $fail): void {
            foreach ($this->selected($value) as $item) {
                if (!$this->exists($item)) {
                    $fail('Выбрано недопустимое значение.');

                    return;
                }
            }
        }];
    }

    /** @param array<int|string, string> $options значение => подпись */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    /** @param class-string<Model> $model */
    public function relation(string $model, string $label = 'name'): static
    {
        if (!class_exists($model) || !is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Select «{$this->name}»: класс {$model} не модель.");
        }

        $this->model = $model;
        $this->labelColumn = $label;

        return $this;
    }

    public function multiple(bool $value = true): static
    {
        $this->multiple = $value;
        $this->sortable = $this->filterable = false;

        return $this;
    }

    public function assets(): array
    {
        return ['wex-smart-select'];
    }

    public function isRemote(): bool
    {
        return $this->model !== null;
    }

    /** Строки поиска для выпадающего списка: [{id, label}, ...]. */
    public function search(string $term): array
    {
        if ($this->model === null) {
            $term = mb_strtolower($term);
            $rows = [];

            foreach ($this->options as $id => $label) {
                if ($term === '' || str_contains(mb_strtolower($label), $term)) {
                    $rows[] = ['id' => (string) $id, 'label' => $label];
                }
            }

            return array_slice($rows, 0, 50);
        }

        $query = ($this->model)::query();
        $like = addcslashes($term, '%_\\');

        if ($term !== '') {
            $query->where($this->labelColumn, 'like', '%' . $like . '%');
        }

        $rows = [];
        foreach ($query->limit(20)->get() as $model) {
            $rows[] = ['id' => (string) $model->getKey(), 'label' => (string) $model->getAttribute($this->labelColumn)];
        }

        return $rows;
    }

    public function client(string $slug = ''): ?array
    {
        return [
            'kind' => 'select',
            'multiple' => $this->multiple,
            'source' => $this->isRemote() ? ['remote' => $this->name] : $this->search(''),
        ];
    }

    public function raw(Request $request): mixed
    {
        return $request->input($this->name);
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        if ($this->fillUsing !== null) {
            return ($this->fillUsing)($raw, $request);
        }

        $items = $this->selected($raw);

        if ($this->multiple) {
            return json_encode($items, JSON_UNESCAPED_UNICODE);
        }

        return $items[0] ?? null;
    }

    /** Значение колонки -> [{id, label}] для компонента. */
    public function toForm(mixed $value): mixed
    {
        $ids = $this->multiple
            ? (is_string($value) ? (array) json_decode($value, true) : (array) $value)
            : ($value === null || $value === '' ? [] : [$value]);

        return array_map(fn ($id) => ['id' => (string) $id, 'label' => $this->label((string) $id)], array_values($ids));
    }

    public function display(mixed $value, array $row = []): mixed
    {
        if ($this->displayUsing !== null) {
            return ($this->displayUsing)($value, $row);
        }

        if ($this->multiple) {
            return implode(', ', array_map(fn (array $i) => $i['label'], $this->toForm($value)));
        }

        return $value === null || $value === '' ? null : $this->label((string) $value);
    }

    /** @return list<string> */
    private function selected(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : [$raw]);

        return array_values(array_filter(array_map('strval', $items), static fn (string $v) => $v !== ''));
    }

    private function exists(string $id): bool
    {
        return $this->model !== null
            ? ($this->model)::find($id) !== null
            : array_key_exists($id, $this->options) || array_key_exists((int) $id, $this->options);
    }

    private function label(string $id): string
    {
        if ($this->model === null) {
            return (string) ($this->options[$id] ?? $this->options[(int) $id] ?? $id);
        }

        $model = ($this->model)::find($id);

        return $model === null ? $id : (string) $model->getAttribute($this->labelColumn);
    }
}
