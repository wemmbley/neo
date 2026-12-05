<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

use Closure;
use InvalidArgumentException;
use Neo\Information\Validator\Validator;
use Neo\Network\Http\Request;

/**
 * Повторяющиеся строки. В колонке лежит JSON-список объектов.
 *
 *     Repeater::make('Items')->fields([Text::make('Title')->rules('required'), Number::make('Qty')]);
 *
 * Внутри поддерживаются Text, Textarea, Number, Boolean, Choice, Color, File и Image. Строки переставляются мышью за ручку;
 * у каждой есть служебный ключ `_k`: по нему файловые поля строки находят свои input'ы и прежние файлы.
 *
 *     Repeater::make('Gallery')->fields([Image::make('Image')->rules('required'), Text::make('Caption')]);
 */
final class Repeater extends Field
{
    public string $view = 'admin::Fields.Repeater';

    /** @var list<Field> */
    private array $children = [];

    protected function configure(): void
    {
        $this->onIndex = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->rules = [function (string $attribute, mixed $value, Closure $fail): void {
            foreach (array_values((array) $value) as $i => $row) {
                $rules = $labels = [];
                foreach ($this->children as $child) {
                    $rules[$child->name] = $child->rulesFor(true);
                    $labels[$child->name] = $child->label;
                }

                $validator = Validator::make((array) $row, $rules, [], $labels);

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
            if (!$field instanceof Text && !$field instanceof Number && !$field instanceof Boolean && !$field instanceof Color && !$field instanceof File && !$field instanceof Choice) {
                throw new InvalidArgumentException("Repeater «{$this->name}»: поле «{$field->name}» (" . $field::class . ") внутри повторителя не поддерживается.");
            }
        }

        foreach ($fields as $field) {
            if ($field instanceof File && $field->isMedia()) {
                throw new InvalidArgumentException("Repeater «{$this->name}»: файловое поле «{$field->name}» хранит файлы в Media, а строка повторителя хранит путь на диске (уберите ->media()).");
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

    /** Пустая строка с значениями по умолчанию (для кнопки «добавить»); ключ `_k` выдаёт JS. */
    public function blank(): array
    {
        $row = ['_k' => ''];

        foreach ($this->children as $child) {
            $row[$child->name] = $child->toForm(null);
        }

        return $row;
    }

    /** Поле-файл строки: копия дочернего поля с именем `{повторитель}__{поле}__{ключ строки}` — под него Dropzone называет input. */
    public function rowField(File $child, string $key): File
    {
        $copy = clone $child;
        $copy->name = $this->name . '__' . $child->name . '__' . $key;

        return $copy;
    }

    /** Ключ строки: только то, что безопасно в имени input'а. */
    private function keyOf(array $row, int $i): string
    {
        $k = preg_replace('/[^A-Za-z0-9]/', '', (string) ($row['_k'] ?? ''));

        return $k === '' || $k === null ? 'r' . $i : $k;
    }

    /** Прежние строки по ключу (для файлов, оставленных пользователем). @return array<string, array<string, mixed>> */
    private function previous(): array
    {
        $rows = is_string($this->original) ? json_decode($this->original, true) : $this->original;
        $out = [];

        foreach (is_array($rows) ? array_values($rows) : [] as $i => $row) {
            is_array($row) && $out[$this->keyOf($row, $i)] = $row;
        }

        return $out;
    }

    /** Строки из запроса. Файловые поля уже содержат загруженные файлы или маркер «оставлен прежний». */
    public function raw(Request $request): mixed
    {
        $input = $request->input($this->name);
        $rows = [];

        foreach (is_array($input) ? array_values($input) : [] as $i => $row) {
            $row = (array) $row;
            $key = $this->keyOf($row, $i);
            $row['_k'] = $key;

            foreach ($this->children as $child) {
                $child instanceof File && $row[$child->name] = $this->rowField($child, $key)->raw($request);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        $rows = [];
        $prev = $this->previous();

        foreach (is_array($raw) ? $raw : [] as $row) {
            $row = (array) $row;
            $key = (string) $row['_k'];
            $item = ['_k' => $key];

            foreach ($this->children as $child) {
                if ($child instanceof File) {
                    $field = $this->rowField($child, $key);
                    $old = $prev[$key][$child->name] ?? null;
                    $field->original = $old;
                    $value = $field->fromInput($row[$child->name] ?? null, $request);
                    $item[$child->name] = $value === Field::SKIP ? $old : $value;

                    continue;
                }

                $value = $child->fromInput($row[$child->name] ?? ($child instanceof Boolean ? '0' : null), $request);
                $item[$child->name] = $value === Field::SKIP ? null : $value;
            }

            $rows[] = $item;
        }

        return json_encode($rows, JSON_UNESCAPED_UNICODE);
    }

    /** Файлы убранных и заменённых строк стираются с диска. */
    public function cleanup(mixed $before, mixed $after): void
    {
        $old = is_string($before) ? json_decode($before, true) : $before;
        $new = is_string($after) ? json_decode($after, true) : $after;
        $alive = [];

        foreach (is_array($new) ? $new : [] as $row) {
            foreach ($this->children as $child) {
                $child instanceof File && is_string($v = $row[$child->name] ?? null) && $alive[$v] = true;
            }
        }

        foreach (is_array($old) ? $old : [] as $row) {
            foreach ($this->children as $child) {
                if ($child instanceof File && is_string($v = $row[$child->name] ?? null) && $v !== '' && !isset($alive[$v])) {
                    $child->cleanup($v, null);
                }
            }
        }
    }

    public function toForm(mixed $value): mixed
    {
        $rows = is_string($value) ? json_decode($value, true) : $value;
        $out = [];

        $prev = $this->previous();

        foreach (is_array($rows) ? array_values($rows) : [] as $i => $row) {
            $key = $this->keyOf((array) $row, $i);
            $item = ['_k' => $key];

            foreach ($this->children as $child) {
                # Файл в повторно показанной форме (после ошибки проверки) не приходит из запроса: берём сохранённый.
                $stored = $child instanceof File ? ($prev[$key][$child->name] ?? null) : null;
                $item[$child->name] = $child->toForm($row[$child->name] ?? $stored);
            }

            $out[] = $item;
        }

        return $out;
    }

    /** Нужные строке библиотеки: перетаскивание и то, что нужно её файловым полям. */
    public function assets(): array
    {
        $assets = ['wex-draggable'];

        foreach ($this->children as $child) {
            array_push($assets, ...$child->assets());
        }

        return array_values(array_unique($assets));
    }
}
