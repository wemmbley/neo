<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

use Closure;
use InvalidArgumentException;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Умный селект (Compilers Smart Select).
 *
 *     Select::make('Status')->options(['draft' => 'Черновик', 'live' => 'Опубликован']);
 *     Select::make('Author', 'author_id')->relation(User::class, 'email');          // поиск на сервере
 *     Select::make('Tags')->options([...])->multiple();                              // в колонке JSON-список
 *     Select::make('Роли', 'roles')->relation(Role::class)->dual();                  // двойной список: слева доступные, справа выбранные
 *     Select::make('Действия', 'actions')->tags(['read', 'create']);                 // теги: ввод + Enter, двойной клик переименовывает
 */
final class Select extends Field
{
    public string $view = 'admin::Fields.Select';
    public bool $multiple = false;
    public string $mode = 'select';
    public bool $creatable = false;
    public bool $slug = false;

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
                    $fail((string) __('admin::ui.select.invalid'));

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

    /** Двойной список: слева все доступные, справа выбранные. Для связей с небольшим числом записей (роли, права). */
    public function dual(bool $value = true): static
    {
        $this->mode = $value ? 'dual' : 'select';

        return $this->multiple($value ? true : $this->multiple);
    }

    /**
     * Теги: значения вводятся текстом (Enter или запятая), двойной клик переименовывает, × удаляет.
     * $suggestions — подсказки (значение или значение => подпись). $slug: приводить ввод к виду read, user-create (a-z, 0-9, _ и -).
     *
     * @param array<int|string, string> $suggestions
     */
    public function tags(array $suggestions = [], bool $slug = true): static
    {
        $this->creatable = true;
        $this->slug = $slug;
        $this->options = array_is_list($suggestions) ? array_combine($suggestions, $suggestions) ?: [] : $suggestions;

        return $this->multiple();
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

    /** Все строки целиком (для двойного списка): [{id, label}, ...]. */
    public function allRows(int $limit = 1000): array
    {
        if ($this->model === null) {
            return $this->search('');
        }

        $rows = [];

        foreach (($this->model)::query()->limit($limit)->get() as $model) {
            $rows[] = ['id' => (string) $model->getKey(), 'label' => (string) $model->getAttribute($this->labelColumn)];
        }

        return $rows;
    }

    public function client(string $slug = ''): ?array
    {
        return [
            'kind' => 'select',
            'multiple' => $this->multiple,
            'mode' => $this->mode,
            'tags' => $this->creatable,
            'slug' => $this->slug,
            'source' => $this->mode === 'dual' ? $this->allRows() : ($this->isRemote() ? ['remote' => $this->name] : $this->search('')),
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

        # Своё сохранение (pivot): отдаём список выбранных id, а не JSON для колонки.
        if ($this->saveUsing !== null) {
            return $items;
        }

        if ($this->multiple) {
            return json_encode($items, JSON_UNESCAPED_UNICODE);
        }

        return $items[0] ?? null;
    }

    /** Значение колонки -> [{id, label}] для компонента. */
    public function toForm(mixed $value): mixed
    {
        # Значение по умолчанию (->default('draft')) подставляется в пустую форму создания.
        $value ??= $this->default;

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
        if ($this->creatable) {
            return true;
        }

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
