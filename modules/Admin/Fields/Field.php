<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

use Closure;
use Neo\Information\Structures\Str;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;
use Modules\Admin\UI;

/**
 * Базовое поле. Одно поле описывает всё сразу: колонку таблицы, элемент формы и значение на странице записи.
 *
 *     Text::make('Title')->rules(['required', 'max:255'])->disableSearching();
 *     Text::make('Статус', 'order.status');      // колонка из связи «к одному»: только таблица и просмотр
 *
 * По умолчанию поле сортируется, фильтруется и участвует в общем поиске; отключается disable*().
 * Имя по умолчанию — snake_case от подписи.
 */
abstract class Field
{
    /** Значение «не менять поле» (файл не загружен, пароль пустой). */
    public const SKIP = "\0skip";

    public string $view = '';
    public string $type = 'text';
    public string $name;
    public bool $sortable = true;
    public bool $filterable = true;
    public bool $searchable = true;
    public bool $onIndex = true;
    public bool $onForm = true;
    public bool $onDetail = true;
    public bool $readonly = false;

    /** Поле без собственной колонки (файлы Media): не попадает в запрос таблицы, фильтры и сортировку. */
    public bool $virtual = false;

    /** Класс модели ресурса: выставляет Resource::leaves(), нужен полям, которые ходят в связанные данные. */
    public ?string $modelClass = null;
    public mixed $default = null;
    public ?string $help = null;
    public ?string $placeholder = null;

    /** Значение колонки до сохранения (при создании null): контроллер задаёт его перед fromInput(). */
    public mixed $original = null;

    /** Имя Compilers-рендерера ячейки таблицы или null — просто текст. */
    public ?string $renderer = null;

    /** Путь значения в Compilers-state и имя input'а; страница переопределяет их внутри Repeater. */
    public string $path = '';
    public string $inputName = '';

    /** Путь списка ошибок в Compilers-state; null — ошибок у поля нет (поле внутри повторителя). */
    public ?string $errorPath = null;

    /** @var list<mixed> */
    protected array $rules = [];
    /** @var list<mixed> */
    protected array $creationRules = [];
    /** @var list<mixed> */
    protected array $updateRules = [];

    protected ?Closure $displayUsing = null;
    protected ?Closure $fillUsing = null;
    protected ?Closure $loadUsing = null;
    protected ?Closure $saveUsing = null;

    final public function __construct(public string $label, ?string $name = null)
    {
        $key = UI::isKey($label);
        $this->name = $name ?? Str::snake(str_replace([' ', '-'], '_', $key ? (string) substr((string) strrchr($label, '.'), 1) : $label));
        $this->label = UI::text($label);

        if (str_contains($this->name, '.')) {
            $this->onForm = false;
            $this->readonly = true;
        }

        $this->path = 'form.' . $this->name;
        $this->inputName = $this->name;
        $this->errorPath = 'errors.' . $this->name;
        $this->configure();
    }

    public static function make(string $label, ?string $name = null): static
    {
        return new static($label, $name);
    }

    /** Настройка по умолчанию в наследнике (тип колонки, рендерер). */
    protected function configure(): void {}

    # ---------------------------------------------------------------- fluent

    /** Правила добавляются к встроенным правилам поля (проверка значения Select, JSON редактора ...). */
    public function rules(mixed ...$rules): static
    {
        $this->rules = [...$this->rules, ...$this->flat($rules)];

        return $this;
    }

    public function creationRules(mixed ...$rules): static
    {
        $this->creationRules = [...$this->creationRules, ...$this->flat($rules)];

        return $this;
    }

    public function updateRules(mixed ...$rules): static
    {
        $this->updateRules = [...$this->updateRules, ...$this->flat($rules)];

        return $this;
    }

    public function sortable(bool $value = true): static
    {
        $this->sortable = $value;

        return $this;
    }

    public function disableSorting(): static
    {
        return $this->sortable(false);
    }

    public function disableFiltering(): static
    {
        $this->filterable = false;

        return $this;
    }

    public function disableSearching(): static
    {
        $this->searchable = false;

        return $this;
    }

    public function hideFromIndex(): static
    {
        $this->onIndex = false;

        return $this;
    }

    public function hideFromForm(): static
    {
        $this->onForm = false;

        return $this;
    }

    public function hideFromDetail(): static
    {
        $this->onDetail = false;

        return $this;
    }

    public function onlyOnForms(): static
    {
        $this->onIndex = $this->onDetail = false;

        return $this;
    }

    public function readonly(bool $value = true): static
    {
        $this->readonly = $value;

        return $this;
    }

    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    public function help(string $text): static
    {
        $this->help = UI::text($text);

        return $this;
    }

    public function placeholder(string $text): static
    {
        $this->placeholder = $text;

        return $this;
    }

    /** Значение ячейки и страницы записи: fn (mixed $value, array $row): mixed. */
    public function displayUsing(Closure $callback): static
    {
        $this->displayUsing = $callback;

        return $this;
    }

    /** Своя запись в модель: fn (mixed $input, Request $request): mixed (Field::SKIP — не менять). */
    public function fillUsing(Closure $callback): static
    {
        $this->fillUsing = $callback;

        return $this;
    }

    /**
     * Значение поля берётся не из колонки: fn (Model $record): mixed. Для связей через pivot (роли, теги).
     * Такое поле почти всегда нужно скрыть из таблицы: ->hideFromIndex().
     */
    public function loadUsing(Closure $callback): static
    {
        $this->loadUsing = $callback;

        return $this;
    }

    /**
     * Своё сохранение после записи модели: fn (Model $model, mixed $value, Request $request): void.
     * Значение в колонки модели не попадает. Пример: fn ($user, $ids) => $user->syncRoles(...$ids).
     */
    public function saveUsing(Closure $callback): static
    {
        $this->saveUsing = $callback;

        return $this;
    }

    public function hasLoader(): bool
    {
        return $this->loadUsing !== null;
    }

    public function hasSaver(): bool
    {
        return $this->saveUsing !== null;
    }

    public function load(Model $record): mixed
    {
        return $this->loadUsing === null ? null : ($this->loadUsing)($record);
    }

    public function persist(Model $model, mixed $value, Request $request): void
    {
        $this->saveUsing !== null && ($this->saveUsing)($model, $value, $request);
    }

    # ---------------------------------------------------------------- поведение

    /** Секретное поле (пароль) никогда не уходит в таблицу и на страницу записи. */
    public function isSecret(): bool
    {
        return false;
    }

    public function isRequired(bool $creating = true): bool
    {
        return in_array('required', $this->rulesFor($creating), true);
    }

    /** @return list<mixed> */
    public function rulesFor(bool $creating): array
    {
        return [...$this->rules, ...($creating ? $this->creationRules : $this->updateRules)];
    }

    /** Библиотеки Compilers, нужные полю на форме: wex-datepicker, wex-doc, wex-editor ... */
    public function assets(): array
    {
        return [];
    }

    /** После успешного сохранения: убрать за собой то, что заменено (файлы на диске). $before — прежнее значение колонки. */
    public function cleanup(mixed $before, mixed $after): void {}

    /** Сырое значение из запроса для проверки. */
    public function raw(Request $request): mixed
    {
        return $request->input($this->name);
    }

    /** Значение для записи в модель из проверенного сырого. */
    public function fromInput(mixed $raw, Request $request): mixed
    {
        return $this->fillUsing !== null ? ($this->fillUsing)($raw, $request) : $raw;
    }

    /** Из значения колонки в значение Compilers-state формы. */
    public function toForm(mixed $value): mixed
    {
        return $value ?? $this->default ?? '';
    }

    /** Значение ячейки таблицы и страницы записи. */
    public function display(mixed $value, array $row = []): mixed
    {
        return $this->displayUsing !== null ? ($this->displayUsing)($value, $row) : $value;
    }

    /**
     * Вызывается перед выводом страницы таблицы: один раз на все строки, чтобы поле могло одним запросом
     * подгрузить связанные данные (не N+1).
     *
     * @param list<array<string, mixed>> $rows строки страницы
     */
    public function preload(array $rows, string $primaryColumn): void {}

    /** Колонка DataTable. */
    public function column(): array
    {
        return array_filter([
            'field' => $this->name,
            'label' => $this->label,
            'type' => $this->type,
            'renderer' => $this->renderer,
            'sortable' => $this->sortable,
            'filterable' => $this->filterable,
        ], static fn ($v) => $v !== null);
    }

    /** Конфигурация компонента Compilers для JS страницы (Smart Select, Dropzone) или null. */
    public function client(string $slug = ''): ?array
    {
        return null;
    }

    public function render(array $context = []): string
    {
        return (string) view(UI::field($this->view), ['field' => $this] + $context);
    }

    private function flat(array $rules): array
    {
        $out = [];

        array_walk_recursive($rules, static function ($rule) use (&$out): void {
            $out[] = $rule;
        });

        $final = [];
        foreach ($out as $rule) {
            if (is_string($rule) && str_contains($rule, '|')) {
                array_push($final, ...explode('|', $rule));
            } else {
                $final[] = $rule;
            }
        }

        return $final;
    }
}
