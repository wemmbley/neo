<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Closure;
use Neo\Information\Media\Collections\MediaCollection;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Conversions\ConversionRunner;
use Neo\Information\Media\Events\MediaAdded;
use Neo\Information\Media\Exceptions\CollectionRejectedFile;
use Neo\Information\Media\Exceptions\FileDoesNotExist;
use Neo\Information\Media\Exceptions\FileIsTooBig;
use Neo\Information\Media\Exceptions\FileTypeNotAllowed;
use Neo\Information\Media\Exceptions\MediaException;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Persistence\Storage\Contracts\UploadedFileContract;
use Throwable;

/**
 * Цепочка «файл -> запись media». Создаётся через `$model->addMedia(...)`.
 *
 *   $post->addMedia($request->file('cover'))
 *       ->usingName('Обложка')
 *       ->withCustomProperties(['alt' => 'Закат'])
 *       ->toMediaCollection('cover');
 *
 * Безопасность: имя, расширение и mime от клиента не доверяются. Тип определяется по содержимому,
 * расширение выбирается по типу (см. FileName), запрещённые типы отклоняются, размер проверяется до записи.
 * Исходный файл по умолчанию НЕ удаляется (в отличие от Spatie): `deletingOriginal()` включает удаление.
 */
final class FileAdder
{
    private ?string $name = null;
    private ?string $fileName = null;

    /** @var array<string, mixed> */
    private array $properties = [];

    private ?int $order = null;
    private ?string $conversionsDisk = null;
    private bool $deleteOriginal = false;
    private bool $skipConversions = false;
    private ?Closure $fileNameSanitizer = null;

    /**
     * @param string  $path          локальный путь файла с содержимым
     * @param string  $originalName  имя, из которого строится имя файла по умолчанию
     * @param bool    $temporary     файл создан нами во временной папке: удаляется всегда
     */
    public function __construct(
        private readonly Model&HasMedia $subject,
        private readonly string $path,
        private readonly string $originalName,
        private readonly bool $temporary = false,
        private readonly ?UploadedFileContract $upload = null,
    ) {}

    // ---------------------------------------------------------------- источники

    /**
     * @param string|\SplFileInfo|UploadedFileContract $file путь на диске сервера (не пользовательский ввод!),
     *                                                       SplFileInfo или загруженный файл
     */
    public static function fromFile(Model&HasMedia $subject, mixed $file): self
    {
        if ($file instanceof UploadedFileContract) {
            if (!$file->isValid()) {
                throw new MediaException('Файл не загружен: ' . $file->getErrorMessage());
            }

            return new self($subject, $file->path(), $file->getClientOriginalName(), false, $file);
        }

        $path = $file instanceof \SplFileInfo ? $file->getPathname() : (is_string($file) ? $file : null);

        if ($path === null) {
            throw new MediaException('Источник файла: путь, SplFileInfo или UploadedFile.');
        }

        $real = is_file($path) && is_readable($path) ? realpath($path) : false;

        if ($real === false) {
            throw FileDoesNotExist::at($path);
        }

        return new self($subject, $real, basename($real));
    }

    public static function fromString(Model&HasMedia $subject, string $contents, ?string $fileName = null): self
    {
        $temp = self::tempFile();

        if (file_put_contents($temp, $contents) === false) {
            @unlink($temp);

            throw new MediaException('Не удалось создать временный файл.');
        }

        return new self($subject, $temp, $fileName ?? 'file', true);
    }

    /** @param resource $stream */
    public static function fromStream(Model&HasMedia $subject, $stream, ?string $fileName = null): self
    {
        if (!is_resource($stream)) {
            throw new MediaException('Источник файла: ожидается ресурс-поток.');
        }

        $temp = self::tempFile();
        $target = fopen($temp, 'wb');

        if ($target === false || stream_copy_to_stream($stream, $target) === false) {
            $target !== false && fclose($target);
            @unlink($temp);

            throw new MediaException('Не удалось скопировать поток во временный файл.');
        }

        fclose($target);

        return new self($subject, $temp, $fileName ?? 'file', true);
    }

    /** Строка base64, в том числе `data:image/png;base64,...`. */
    public static function fromBase64(Model&HasMedia $subject, string $base64, ?string $fileName = null): self
    {
        if (preg_match('/^data:[^;,]*;base64,/i', $base64, $m) === 1) {
            $base64 = substr($base64, strlen($m[0]));
        }

        $contents = base64_decode($base64, true);

        if ($contents === false) {
            throw new MediaException('Некорректная строка base64.');
        }

        return self::fromString($subject, $contents, $fileName);
    }

    // ---------------------------------------------------------------- настройка

    /** Имя для показа (без расширения). */
    public function usingName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    /** Желаемое имя файла: будет очищено, расширение подберётся по содержимому. */
    public function usingFileName(string $fileName): static
    {
        $this->fileName = $fileName;

        return $this;
    }

    /** @param array<string, mixed> $properties */
    public function withCustomProperties(array $properties): static
    {
        $this->properties = $properties;

        return $this;
    }

    public function setOrder(int $order): static
    {
        $this->order = $order;

        return $this;
    }

    public function storingConversionsOnDisk(string $disk): static
    {
        $this->conversionsDisk = $disk;

        return $this;
    }

    /** Удалить исходный файл после успешного сохранения (только для путей на диске; загруженные и так временные). */
    public function deletingOriginal(): static
    {
        $this->deleteOriginal = true;

        return $this;
    }

    /** Оставить исходный файл (так и работает по умолчанию; метод для совместимости со Spatie). */
    public function preservingOriginal(): static
    {
        $this->deleteOriginal = false;

        return $this;
    }

    /** Свой способ чистки имени файла: `fn (string $fileName): string`. Результат всё равно проходит FileName. */
    public function sanitizingFileName(Closure $callback): static
    {
        $this->fileNameSanitizer = $callback;

        return $this;
    }

    /** Не строить конверсии при сохранении (их можно сделать позже `media:regenerate`). */
    public function withoutConversions(): static
    {
        $this->skipConversions = true;

        return $this;
    }

    // ----------------------------------------------------------------- сохранение

    /**
     * Проверить, сохранить файл на диск и создать запись.
     *
     * @throws FileDoesNotExist|FileIsTooBig|FileTypeNotAllowed|CollectionRejectedFile|MediaException
     */
    public function toMediaCollection(string $collection = 'default', ?string $disk = null): Media
    {
        try {
            return $this->store($collection, $disk);
        } finally {
            $this->temporary && @unlink($this->path);
        }
    }

    /** Синоним: `toMediaLibrary()` из Spatie. */
    public function toMediaLibrary(string $collection = 'default', ?string $disk = null): Media
    {
        return $this->toMediaCollection($collection, $disk);
    }

    private function store(string $collectionName, ?string $diskName): Media
    {
        if (!$this->subject->exists) {
            throw new MediaException(
                $this->subject::class . ' ещё не сохранена в БД: сначала save(), затем addMedia().'
            );
        }

        if (!is_file($this->path) || !is_readable($this->path)) {
            throw FileDoesNotExist::at($this->path);
        }

        if (preg_match('/^[A-Za-z0-9_.-]{1,128}$/', $collectionName) !== 1) {
            throw new MediaException("Недопустимое имя коллекции [{$collectionName}].");
        }

        $manager = MediaManager::current();
        $collection = $this->subject->getMediaCollection($collectionName);
        $size = (int) filesize($this->path);
        $mime = $this->detectMime();

        $this->validate($manager, $collection, $collectionName, $size, $mime);

        $fileName = $this->buildFileName($manager, $mime);
        $name = $this->name ?? FileName::stem(pathinfo($this->originalName, PATHINFO_FILENAME));
        $disk = $diskName ?? $collection?->diskName ?? $manager->defaultDisk();
        $conversionsDisk = $this->conversionsDisk ?? $collection?->conversionsDiskName ?? $manager->configuredConversionsDisk();
        $target = $manager->disk($disk);

        $class = $manager->modelClass();
        [$width, $height] = $this->dimensions($mime);

        /** @var Media $media */
        $media = new $class();
        $media->forceFill([
            'model_type' => $this->subject::class,
            'model_id' => $this->subject->getKey(),
            'uuid' => self::uuid(),
            'collection_name' => $collectionName,
            'name' => $name,
            'file_name' => $fileName,
            'mime_type' => $mime,
            'disk' => $disk,
            'conversions_disk' => $conversionsDisk,
            'size' => $size,
            'hash' => hash_file('sha256', $this->path) ?: null,
            'width' => $width,
            'height' => $height,
            'custom_properties' => $this->properties,
            'generated_conversions' => [],
            'order_column' => $this->order ?? $this->nextOrder($class, $collectionName),
        ]);
        $media->save();

        # Файл пишем после записи в БД: путь зависит от id. Если запись файла не удалась, откатываем запись.
        try {
            $this->write($target, $media->getDirectory() . $fileName);
        } catch (Throwable $e) {
            $media->deleteFiles();
            $media->forceDelete();

            throw $e;
        }

        $media->setModel($this->subject);
        $this->subject->flushMediaCache();

        $manager->dispatch(new MediaAdded($media));

        if ($collection !== null) {
            $this->enforceCollectionLimits($collection, $media);
        }

        if (!$this->skipConversions) {
            (new ConversionRunner($manager))->dispatch($media);
        }

        $this->deleteOriginal && $this->upload === null && !$this->temporary && @unlink($this->path);

        return $media;
    }

    private function validate(MediaManager $manager, ?MediaCollection $collection, string $collectionName, int $size, string $mime): void
    {
        MediaGuard::validate($manager, $collection, $collectionName, $this->path, $size, $mime);
    }

    private function buildFileName(MediaManager $manager, string $mime): string
    {
        $desired = $this->fileName ?? $this->originalName;

        if ($this->fileNameSanitizer !== null) {
            $desired = (string) ($this->fileNameSanitizer)($desired);
        }

        return FileName::make($desired, $mime, $manager->deniedExtensions());
    }

    private function detectMime(): string
    {
        return MediaGuard::detectMime($this->path);
    }

    /** @return array{0: ?int, 1: ?int} */
    private function dimensions(string $mime): array
    {
        if (!str_starts_with($mime, 'image/')) {
            return [null, null];
        }

        $info = @getimagesize($this->path);

        return $info === false ? [null, null] : [(int) $info[0], (int) $info[1]];
    }

    private function write(\Neo\Information\Persistence\Storage\Contracts\DiskContract $disk, string $path): void
    {
        $stream = fopen($this->path, 'rb');

        if ($stream === false) {
            throw FileDoesNotExist::at($this->path);
        }

        try {
            if (!$disk->putStream($path, $stream, ['overwrite' => true])) {
                throw new MediaException("Не удалось записать файл [{$path}] на диск.");
            }
        } finally {
            fclose($stream);
        }
    }

    /** @param class-string<Media> $class */
    private function nextOrder(string $class, string $collection): int
    {
        $max = $class::query()
            ->where('model_type', '=', $this->subject::class)
            ->where('model_id', '=', $this->subject->getKey())
            ->where('collection_name', '=', $collection)
            ->max('order_column');

        return (int) $max + 1;
    }

    /** singleFile() и onlyKeepLatest(): лишние (старые) файлы удаляются. */
    private function enforceCollectionLimits(MediaCollection $collection, Media $added): void
    {
        $keep = $collection->singleFile ? 1 : $collection->onlyKeepLatest;

        if ($keep === null) {
            return;
        }

        $class = $added::class;
        $all = $class::query()
            ->where('model_type', '=', $this->subject::class)
            ->where('model_id', '=', $this->subject->getKey())
            ->where('collection_name', '=', $collection->name)
            ->orderBy('id', 'desc')
            ->get();

        foreach ($all as $i => $item) {
            if ($i >= $keep) {
                $item->delete();
            }
        }

        $this->subject->flushMediaCache();
    }

    private static function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'neo-media-');

        if ($path === false) {
            throw new MediaException('Не удалось создать временный файл.');
        }

        return $path;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $hex = bin2hex($b);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
