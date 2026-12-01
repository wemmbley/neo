<?php

declare(strict_types=1);

namespace Neo\Information\Media\Models;

use DateTimeInterface;
use Neo\Foundation\Config\DotNotation;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Events\MediaDeleted;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Support\MimeTypes;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Persistence\Storage\Contracts\DiskContract;

/**
 * Один прикреплённый файл. Таблица: media.
 *
 *   $media->getUrl();              // оригинал
 *   $media->getUrl('thumb');       // конверсия (пока она не готова, вернётся URL оригинала)
 *   $media->getCustomProperty('alt');
 *
 * Принадлежит одной модели (`model_type` + `model_id`). Файлы лежат на диске `disk` по пути
 * от генератора путей (по умолчанию `{id}/{file_name}`, конверсии в `{id}/conversions/`).
 *
 * Удаляйте через `$media->delete()`: только так вместе с записью уходят файлы.
 * Массовый `Media::query()->delete()` файлы не трогает (после него запустите `media:clean`).
 */
class Media extends Model
{
    protected ?string $table = 'media';

    #[PrimaryKey]
    public int $id;

    public string $model_type;
    public int $model_id;

    public string $uuid;
    public string $collection_name = 'default';

    /** Имя для показа: без расширения, можно менять. */
    public string $name;

    /** Имя файла на диске. Менять нельзя: от него зависят пути конверсий. */
    public string $file_name;

    public ?string $mime_type = null;
    public string $disk;
    public ?string $conversions_disk = null;
    public int $size = 0;

    /** sha256 содержимого оригинала. */
    public ?string $hash = null;

    public ?int $width = null;
    public ?int $height = null;

    /** @var array<string, mixed> */
    public array $custom_properties = [];

    /** @var array<string, string|false> конверсия => имя готового файла (false: не получилась) */
    public array $generated_conversions = [];

    public ?int $order_column = null;

    public ?string $created_at = null;
    public ?string $updated_at = null;

    private ?Model $ownerCache = null;

    // ---------------------------------------------------------------- владелец

    /** Модель-владелец (один запрос, затем кеш). null, если запись владельца удалена. */
    public function model(): ?Model
    {
        if ($this->ownerCache !== null) {
            return $this->ownerCache;
        }

        $class = $this->model_type;

        # model_type приходит из БД: ходим только к настоящим моделям с медиа.
        if (!class_exists($class) || !is_subclass_of($class, Model::class) || !is_subclass_of($class, HasMedia::class)) {
            return null;
        }

        return $this->ownerCache = $class::find($this->model_id);
    }

    /** Подставить уже загруженного владельца и не делать лишний запрос. */
    public function setModel(Model $owner): static
    {
        $this->ownerCache = $owner;

        return $this;
    }

    // ------------------------------------------------------------------- диски

    public function disk(): DiskContract
    {
        return MediaManager::current()->disk($this->disk);
    }

    public function conversionsDisk(): DiskContract
    {
        return MediaManager::current()->disk($this->conversions_disk ?? $this->disk);
    }

    public function conversionsDiskName(): string
    {
        return $this->conversions_disk ?? $this->disk;
    }

    // ---------------------------------------------------------- пути и ссылки

    /** Путь файла на диске: оригинал или конверсия. */
    public function getDiskPath(string $conversion = ''): string
    {
        $paths = MediaManager::current()->pathGenerator();

        if ($conversion === '' || !$this->hasGeneratedConversion($conversion)) {
            return $paths->path($this) . $this->file_name;
        }

        return $paths->pathForConversions($this) . $this->generated_conversions[$conversion];
    }

    /** Каталог оригинала (с `/` на конце). */
    public function getDirectory(): string
    {
        return MediaManager::current()->pathGenerator()->path($this);
    }

    /** Каталог конверсий (с `/` на конце). */
    public function getConversionsDirectory(): string
    {
        return MediaManager::current()->pathGenerator()->pathForConversions($this);
    }

    /** URL файла. Требует диск с `serve = true`. Конверсия, которой ещё нет, заменяется оригиналом. */
    public function getUrl(string $conversion = ''): string
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();
        $url = $disk->url($this->getDiskPath($conversion));

        if (MediaManager::current()->versionUrls() && $this->updated_at !== null) {
            $stamp = strtotime((string) $this->updated_at) ?: 0;
            $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . $stamp;
        }

        return $url;
    }

    /** Первый готовый URL из списка конверсий, иначе URL оригинала. */
    public function getAvailableUrl(array $conversions): string
    {
        foreach ($conversions as $name) {
            if ($this->hasGeneratedConversion((string) $name)) {
                return $this->getUrl((string) $name);
            }
        }

        return $this->getUrl();
    }

    /** Путь в файловой системе (только диски с локальным драйвером). */
    public function getPath(string $conversion = ''): string
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();

        return $disk->path($this->getDiskPath($conversion));
    }

    /** Временная ссылка (S3-подобные диски или свой обработчик `buildTemporaryUrlsUsing`). */
    public function getTemporaryUrl(DateTimeInterface $expiration, string $conversion = '', array $options = []): string
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();

        return $disk->temporaryUrl($this->getDiskPath($conversion), $expiration, $options);
    }

    // --------------------------------------------------------------- содержимое

    public function contents(string $conversion = ''): string
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();

        return $disk->get($this->getDiskPath($conversion));
    }

    /** @return resource */
    public function stream(string $conversion = '')
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();

        return $disk->readStream($this->getDiskPath($conversion));
    }

    /** Ответ «показать файл» (inline только для безопасных типов, иначе скачивание). */
    public function toResponse(string $conversion = ''): mixed
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();

        return $disk->response($this->getDiskPath($conversion), $this->file_name);
    }

    /** Ответ «скачать» (всегда attachment). */
    public function download(?string $name = null, string $conversion = ''): mixed
    {
        $useConversion = $conversion !== '' && $this->hasGeneratedConversion($conversion);
        $disk = $useConversion ? $this->conversionsDisk() : $this->disk();

        return $disk->download($this->getDiskPath($conversion), $name ?? $this->file_name);
    }

    // -------------------------------------------------------------------- тип

    public function extension(): string
    {
        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
    }

    /** image, video, audio, pdf, document, archive, text или other. */
    public function type(): string
    {
        return MimeTypes::type($this->mime_type);
    }

    public function isImage(): bool
    {
        return $this->type() === 'image';
    }

    /** `1.5 MB`. */
    public function humanReadableSize(int $precision = 1): string
    {
        $size = max(0, $this->size);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }

        return ($i === 0 ? (string) (int) $size : number_format($size, $precision, '.', '')) . ' ' . $units[$i];
    }

    // ----------------------------------------------------- custom properties

    /** Значение по ключу с точечной нотацией: `getCustomProperty('seo.title')`. */
    public function getCustomProperty(string $key, mixed $default = null): mixed
    {
        return DotNotation::get($this->custom_properties, $key, $default);
    }

    public function hasCustomProperty(string $key): bool
    {
        return DotNotation::has($this->custom_properties, $key);
    }

    /** Записывает в объект; сохраните вызовом `save()`. */
    public function setCustomProperty(string $key, mixed $value): static
    {
        $props = $this->custom_properties;
        DotNotation::set($props, $key, $value);
        $this->custom_properties = $props;

        return $this;
    }

    public function forgetCustomProperty(string $key): static
    {
        $props = $this->custom_properties;
        $segments = explode('.', $key);
        $last = array_pop($segments);
        $node = &$props;

        foreach ($segments as $segment) {
            if (!isset($node[$segment]) || !is_array($node[$segment])) {
                return $this;
            }

            $node = &$node[$segment];
        }

        unset($node[$last]);
        $this->custom_properties = $props;

        return $this;
    }

    // -------------------------------------------------------------- конверсии

    public function hasGeneratedConversion(string $conversion): bool
    {
        return is_string($this->generated_conversions[$conversion] ?? null);
    }

    /** @return array<string, bool> конверсия => получилась ли */
    public function getGeneratedConversions(): array
    {
        return array_map(static fn (mixed $file): bool => is_string($file), $this->generated_conversions);
    }

    /** Запомнить результат конверсии в объекте (`save()` вызывает вызывающий). */
    public function markConversion(string $conversion, string|false $file): static
    {
        $all = $this->generated_conversions;
        $all[$conversion] = $file;
        $this->generated_conversions = $all;

        return $this;
    }

    // -------------------------------------------------------------- порядок

    /**
     * Задать порядок: `Media::setNewOrder([3, 1, 2])` делает записи 3, 1, 2 первой, второй и третьей.
     *
     * @param list<int|string> $ids
     */
    public static function setNewOrder(array $ids, int $startOrder = 1): void
    {
        $db = (new static())->getConnection();

        $db->transaction(static function () use ($db, $ids, $startOrder): void {
            foreach (array_values($ids) as $i => $id) {
                $db->table((new static())->getTable())->where('id', '=', $id)->update(['order_column' => $startOrder + $i]);
            }
        });
    }

    // ------------------------------------------------------------ копирование

    /**
     * Копия файла (с именем, свойствами и конверсиями) в другую модель.
     *
     * @param Model&HasMedia $to
     */
    public function copy(Model&HasMedia $to, string $collection = 'default', ?string $disk = null, ?string $fileName = null): self
    {
        $stream = $this->stream();

        try {
            return $to->addMediaFromStream($stream)
                ->usingName($this->name)
                ->usingFileName($fileName ?? $this->file_name)
                ->withCustomProperties($this->custom_properties)
                ->toMediaCollection($collection, $disk ?? $this->disk);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** Копия в другую модель и удаление этой записи. */
    public function move(Model&HasMedia $to, string $collection = 'default', ?string $disk = null, ?string $fileName = null): self
    {
        $copy = $this->copy($to, $collection, $disk, $fileName);
        $this->delete();

        return $copy;
    }

    // ----------------------------------------------------------------- удаление

    /** Удаляет запись и файлы (оригинал и конверсии). */
    public function forceDelete(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $snapshot = clone $this;
        $deleted = parent::forceDelete();

        if ($deleted) {
            $filesDeleted = $snapshot->deleteFiles();
            MediaManager::current()->dispatch(new MediaDeleted($snapshot, $filesDeleted));
        }

        return $deleted;
    }

    /**
     * Удалить только файлы записи. Возвращает false, если что-то удалить не удалось.
     * Каталоги удаляются, лишь когда опустели.
     */
    public function deleteFiles(): bool
    {
        $ok = true;
        $disk = $this->disk();
        $conversionsDisk = $this->conversionsDisk();

        $ok = $disk->delete($this->getDirectory() . $this->file_name) && $ok;

        foreach ($this->generated_conversions as $file) {
            if (is_string($file)) {
                $ok = $conversionsDisk->delete($this->getConversionsDirectory() . $file) && $ok;
            }
        }

        $this->removeEmptyDirectory($conversionsDisk, $this->getConversionsDirectory());
        $this->removeEmptyDirectory($disk, $this->getDirectory());

        return $ok;
    }

    private function removeEmptyDirectory(DiskContract $disk, string $directory): void
    {
        $directory = trim($directory, '/');

        # Общий каталог (корень диска) не трогаем никогда, даже пустой.
        if ($directory === '' || !$disk->directoryExists($directory)) {
            return;
        }

        if ($disk->files($directory) === [] && $disk->directories($directory) === []) {
            $disk->deleteDirectory($directory);
        }
    }
}
