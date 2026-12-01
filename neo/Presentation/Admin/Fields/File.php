<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Closure;
use LogicException;
use Neo\Information\Media\Exceptions\MediaException;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Models\Media;
use Neo\Information\Media\Support\MediaGuard;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Persistence\Storage\Storage;
use Neo\Network\Http\Request;

/**
 * Файл. Выбор через Wex Dropzone (режим form). Пустой выбор ничего не меняет.
 *
 * Обычный режим: в колонке лежит путь на диске (admin.disk), галочка «удалить» стирает ссылку.
 *
 * Режим Media (`->media('cover')`): файлы хранит библиотека Media, у поля нет своей колонки. Модель должна
 * подключать InteractsWithMedia. Проверки типа/размера берутся из коллекции модели (acceptsMimeTypes ...).
 *
 *     Image::make('Обложка')->media('cover', 'thumb');            // один файл, превью — конверсия thumb
 *     File::make('Документы')->media('docs')->multiple(10);       // до 10 файлов
 */
class File extends Field
{
    public string $view = 'admin::fields.file';
    public string $accept = '';
    public int $maxKb = 10240;

    /** Коллекция Media; null — обычный режим (путь в колонке). */
    public ?string $collection = null;

    /** Сколько файлов можно загрузить за одну отправку формы (1 — «один файл», новый заменяет старый). */
    public int $max = 1;

    /** Конверсия для превью (пустая — оригинал). */
    public string $conversion = '';

    /** @var array<string, string> id записи => URL превью (заполняет preload()) */
    private array $thumbs = [];

    private string $primary = 'id';

    protected function configure(): void
    {
        $this->renderer = 'AdminLink';
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->rules = [function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $files = is_array($value) ? array_values($value) : [$value];

            if ($this->collection !== null && count($files) > $this->max) {
                $fail((string) __('admin::ui.validation.files_max', ['max' => $this->max]));

                return;
            }

            foreach ($files as $file) {
                if (!is_object($file) || !method_exists($file, 'isValid') || !$file->isValid()) {
                    $fail((string) __('admin::ui.validation.file_missing'));

                    return;
                }

                if ($file->getSize() > $this->maxKb * 1024) {
                    $fail((string) __('admin::ui.validation.file_big', ['kb' => $this->maxKb]));

                    return;
                }

                if ($this->collection !== null && ($message = $this->mediaProblem($file)) !== null) {
                    $fail($message);

                    return;
                }
            }
        }];
    }

    /** Файлы хранит библиотека Media: у поля нет колонки. */
    public function media(string $collection = 'default', string $conversion = ''): static
    {
        $this->collection = $collection;
        $this->conversion = $conversion;
        $this->virtual = true;

        return $this;
    }

    /** Несколько файлов (только режим Media). */
    public function multiple(int $max = 10): static
    {
        $this->max = max(1, $max);

        return $this;
    }

    /** Конверсия для превью в таблице и форме. */
    public function conversion(string $name): static
    {
        $this->conversion = $name;

        return $this;
    }

    public function isMedia(): bool
    {
        return $this->collection !== null;
    }

    public function isMultiple(): bool
    {
        return $this->max > 1;
    }

    /** Проверка по правилам коллекции модели (типы, размер, запрещённые расширения); null — файл подходит. */
    private function mediaProblem(object $file): ?string
    {
        try {
            $collection = null;

            if ($this->modelClass !== null) {
                $model = new ($this->modelClass)();
                $collection = method_exists($model, 'getMediaCollection') ? $model->getMediaCollection((string) $this->collection) : null;
            }

            MediaGuard::inspect(MediaManager::current(), $collection, (string) $this->collection, $file->path(), $file->getClientOriginalName());
        } catch (MediaException $e) {
            return $e->getMessage();
        }

        return null;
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
        return [
            'kind' => 'file', 'accept' => $this->accept, 'image' => $this instanceof Image,
            'multiple' => $this->isMultiple(), 'maxFiles' => $this->max,
        ];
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

        if ($this->collection !== null) {
            return array_values(array_filter(is_array($raw) ? $raw : [$raw], static fn (mixed $f): bool => is_object($f)));
        }

        if (is_object($raw)) {
            $stored = $raw->storePublicly((string) config('admin.upload_dir', 'admin'), (string) config('admin.disk', 'public'));

            return $stored === false ? self::SKIP : $stored;
        }

        return $request->input($this->name . '__remove') === '1' ? null : self::SKIP;
    }

    public function hasLoader(): bool
    {
        return $this->collection !== null || parent::hasLoader();
    }

    public function hasSaver(): bool
    {
        return $this->collection !== null || parent::hasSaver();
    }

    /** Режим Media: файлы коллекции записи. @return list<array{id: int, name: string, url: string, thumb: string}> */
    public function load(Model $record): mixed
    {
        if ($this->collection === null) {
            return parent::load($record);
        }

        $items = [];

        foreach ($record->getMedia($this->collection) as $media) {
            $items[] = $this->item($media);
        }

        return $items;
    }

    /** Режим Media: удалить отмеченные, затем добавить загруженные. Файлы чужой записи удалить нельзя. */
    public function persist(Model $model, mixed $value, Request $request): void
    {
        if ($this->collection === null) {
            parent::persist($model, $value, $request);

            return;
        }

        if (!method_exists($model, 'addMedia')) {
            throw new LogicException('Модель ' . $model::class . ' должна подключать InteractsWithMedia для поля [' . $this->name . '].');
        }

        $remove = $request->input($this->name . '__remove');

        if ($remove === '1' && !$this->isMultiple()) {
            $model->clearMediaCollection($this->collection);
        } else {
            foreach ((array) $remove as $id) {
                is_scalar($id) && ctype_digit((string) $id) && $model->deleteMedia((int) $id);
            }
        }

        $uploads = is_array($value) ? $value : [];
        $added = [];

        foreach ($uploads as $file) {
            $added[] = $model->addMedia($file)->toMediaCollection($this->collection);
        }

        if ($added !== [] && !$this->isMultiple()) {
            $model->clearMediaCollectionExcept($this->collection, $added);
        }
    }

    /** Таблица: одним запросом берём превью всех строк страницы. */
    public function preload(array $rows, string $primaryColumn): void
    {
        $this->thumbs = [];
        $this->primary = $primaryColumn;

        if ($this->collection === null || $this->modelClass === null) {
            return;
        }

        $ids = array_values(array_filter(array_map(static fn (array $r): mixed => $r[$primaryColumn] ?? null, $rows), static fn (mixed $v): bool => $v !== null));

        if ($ids === []) {
            return;
        }

        $items = MediaManager::current()->modelClass()::query()
            ->where('model_type', $this->modelClass)
            ->where('collection_name', $this->collection)
            ->whereIn('model_id', $ids)
            ->get();

        $list = is_array($items) ? $items : (method_exists($items, 'all') ? $items->all() : []);
        usort($list, static fn (Media $a, Media $b): int => [$a->order_column ?? PHP_INT_MAX, $a->getKey()] <=> [$b->order_column ?? PHP_INT_MAX, $b->getKey()]);

        foreach ($list as $media) {
            $this->thumbs[(string) $media->model_id] ??= $media->getUrl($this->conversion);
        }
    }

    /** @return array{id: int, name: string, url: string, thumb: string} */
    private function item(Media $media): array
    {
        return [
            'id' => (int) $media->getKey(),
            'name' => $media->file_name,
            'url' => $media->getUrl(),
            'thumb' => $media->getUrl($this->conversion),
        ];
    }

    /** Значение формы: ссылка на текущий файл (Media: файл или список файлов). */
    public function toForm(mixed $value): mixed
    {
        if ($this->collection !== null) {
            $items = is_array($value) ? array_values($value) : [];

            return $this->isMultiple() ? $items : ($items[0] ?? null);
        }

        return $value === null || $value === '' ? null : ['name' => basename((string) $value), 'url' => $this->url((string) $value)];
    }

    public function display(mixed $value, array $row = []): mixed
    {
        if ($this->displayUsing !== null) {
            return ($this->displayUsing)($value, $row);
        }

        if ($this->collection !== null) {
            return $this->thumbs[(string) ($row[$this->primary] ?? '')] ?? null;
        }

        return $value === null || $value === '' ? null : $this->url((string) $value);
    }

    public function url(string $path): string
    {
        return Storage::disk((string) config('admin.disk', 'public'))->url($path);
    }
}
