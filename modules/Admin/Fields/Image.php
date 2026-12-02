<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

/**
 * Картинка: то же, что File, но с миниатюрой в таблице и редактором в дропзоне (кадрирование, поворот, фильтры).
 *
 *     Image::make('Обложка')->cropper(16 / 9)->output('image/webp', 0.85, 1600);
 *     Image::make('Аватар')->cropper(1, lock: true)->filters(['grayscale', 'sepia']);
 *     Image::make('Фото')->withoutEditor();
 *
 * Настройки уходят в Dropzone как есть: что не покрыто методами, задаётся через ->editor([...]).
 */
final class Image extends File
{
    public string $accept = 'image/*';

    /** Настройки редактора; null — редактор выключен. */
    public ?array $editor = ['extensions' => ['crop', 'filters']];

    protected function configure(): void
    {
        parent::configure();
        $this->renderer = 'AdminThumb';
    }

    /**
     * Кадрирование: пропорция (число, 'original' или 0 — свободно). lock запрещает менять её в редакторе;
     * $aspects — список пропорций для выбора (числа или ['label' => ..., 'value' => ...]).
     *
     * @param list<float|int|string|array{label: string, value: float|int|string}>|null $aspects
     */
    public function cropper(float|int|string $aspect = 0, bool $lock = false, ?array $aspects = null): static
    {
        $crop = ['aspect' => $aspect, 'lock' => $lock];
        $aspects !== null && $crop['aspects'] = $aspects;

        return $this->merge(['crop' => $crop, 'extensions' => $this->with('crop')]);
    }

    /**
     * Фильтры: true — все по умолчанию; список имён оставляет только их; ['presets' => [...]] — свои пресеты.
     *
     * @param bool|list<string>|array<string, mixed> $filters
     */
    public function filters(bool|array $filters = true): static
    {
        if ($filters === false) {
            return $this->merge(['extensions' => $this->without('filters')]);
        }

        $opts = $filters === true ? [] : (array_is_list($filters) ? ['list' => $filters] : $filters);

        return $this->merge(['filters' => $opts, 'extensions' => $this->with('filters')]);
    }

    /** Итоговый файл: формат, качество 0..1 и предельные размеры в пикселях. */
    public function output(string $type = 'image/webp', float $quality = 0.9, ?int $maxWidth = null, ?int $maxHeight = null): static
    {
        return $this->merge(['output' => array_filter(
            ['type' => $type, 'quality' => $quality, 'maxWidth' => $maxWidth, 'maxHeight' => $maxHeight],
            static fn (mixed $v): bool => $v !== null,
        )]);
    }

    /** Любые опции Dropzone.editor (extensions, meta, mode, texts ...). */
    public function editor(array $options): static
    {
        return $this->merge($options);
    }

    /** Загружать как есть, без окна редактирования. */
    public function withoutEditor(): static
    {
        $this->editor = null;

        return $this;
    }

    protected function editorConfig(): array
    {
        return $this->editor === null ? ['enabled' => false] : ['enabled' => true] + $this->editor;
    }

    private function merge(array $options): static
    {
        $this->editor = array_replace_recursive($this->editor ?? ['extensions' => []], $options);

        # Список расширений заменяется целиком, а не склеивается по индексам.
        isset($options['extensions']) && $this->editor['extensions'] = $options['extensions'];

        return $this;
    }

    /** @return list<string> */
    private function with(string $extension): array
    {
        return array_values(array_unique([...($this->editor['extensions'] ?? []), $extension]));
    }

    /** @return list<string> */
    private function without(string $extension): array
    {
        return array_values(array_diff($this->editor['extensions'] ?? [], [$extension]));
    }
}
