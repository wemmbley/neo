<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Closure;
use Neo\Information\Persistence\Storage\Storage;
use Neo\Network\Http\Request;

/**
 * Файл. В колонке лежит путь на диске (admin.disk). Выбор файла через Wex Dropzone (режим form).
 * Пустой выбор не меняет файл; галочка «удалить» стирает ссылку.
 */
class File extends Field
{
    public string $view = 'admin::fields.file';
    public string $accept = '';
    public int $maxKb = 10240;

    protected function configure(): void
    {
        $this->renderer = 'AdminLink';
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->rules = [function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (!is_object($value) || !method_exists($value, 'isValid') || !$value->isValid()) {
                $fail('Файл не загружен.');

                return;
            }

            if ($value->getSize() > $this->maxKb * 1024) {
                $fail('Файл больше ' . $this->maxKb . ' КБ.');
            }
        }];
    }

    public function accept(string $accept): static
    {
        $this->accept = $accept;

        return $this;
    }

    public function maxKb(int $kb): static
    {
        $this->maxKb = $kb;

        return $this;
    }

    public function assets(): array
    {
        return ['wex-dropzone'];
    }

    public function client(string $slug = ''): ?array
    {
        return ['kind' => 'file', 'accept' => $this->accept, 'image' => $this instanceof Image];
    }

    public function raw(Request $request): mixed
    {
        return $request->hasFile($this->name) ? $request->file($this->name) : null;
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        if ($this->fillUsing !== null) {
            return ($this->fillUsing)($raw, $request);
        }

        if (is_object($raw)) {
            $stored = $raw->storePublicly((string) config('admin.upload_dir', 'admin'), (string) config('admin.disk', 'public'));

            return $stored === false ? self::SKIP : $stored;
        }

        return $request->input($this->name . '__remove') === '1' ? null : self::SKIP;
    }

    /** Значение формы: ссылка на текущий файл. */
    public function toForm(mixed $value): mixed
    {
        return $value === null || $value === '' ? null : ['name' => basename((string) $value), 'url' => $this->url((string) $value)];
    }

    public function display(mixed $value, array $row = []): mixed
    {
        if ($this->displayUsing !== null) {
            return ($this->displayUsing)($value, $row);
        }

        return $value === null || $value === '' ? null : $this->url((string) $value);
    }

    public function url(string $path): string
    {
        return Storage::disk((string) config('admin.disk', 'public'))->url($path);
    }
}
