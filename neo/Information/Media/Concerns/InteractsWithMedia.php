<?php

declare(strict_types=1);

namespace Neo\Information\Media\Concerns;

use Closure;
use Neo\Information\Media\Collections\MediaCollection;
use Neo\Information\Media\Conversions\Conversion;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Models\Media;
use Neo\Information\Media\Support\FileAdder;
use Neo\Information\Persistence\ORM\Attributes\Relations\MorphMany as MorphManyDefinition;
use Neo\Information\Persistence\ORM\Relations\Relation;
use Neo\Information\Persistence\ORM\Relations\RelationFactory;

/**
 * Файлы для модели (в духе spatie/laravel-medialibrary).
 *
 *   final class Post extends Model implements HasMedia
 *   {
 *       use InteractsWithMedia;
 *
 *       public function registerMediaCollections(): void
 *       {
 *           $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png']);
 *       }
 *
 *       public function registerMediaConversions(?Media $media = null): void
 *       {
 *           $this->addMediaConversion('thumb')->cover(300, 200)->format('webp');
 *       }
 *   }
 *
 *   $post->addMedia($request->file('cover'))->toMediaCollection('cover');
 *   $post->getFirstMediaUrl('cover', 'thumb');
 *
 * Чтобы грузить медиа пачкой (`Post::with('media')`), объявите отношение атрибутом:
 * `#[MorphMany(Media::class, 'model', name: 'media')]`. Без него всё работает, но медиа
 * каждого поста читаются отдельным запросом.
 *
 * Приватные свойства трейта объявлены намеренно: ORM видит только публичные,
 * а необъявленные превратились бы в «динамические атрибуты» и попали бы в БД.
 */
trait InteractsWithMedia
{
    /** @var array<string, MediaCollection> */
    private array $mediaCollectionDefs = [];

    private bool $mediaCollectionsRegistered = false;

    /** @var list<Conversion> */
    private array $mediaConversionDefs = [];

    // -------------------------------------------------------------- объявления

    /** Переопределите: объявите коллекции через addMediaCollection(). */
    public function registerMediaCollections(): void {}

    /** Переопределите: объявите конверсии через addMediaConversion(). `$media` null при общем запросе. */
    public function registerMediaConversions(?Media $media = null): void {}

    public function addMediaCollection(string $name): MediaCollection
    {
        return $this->mediaCollectionDefs[$name] = new MediaCollection($name);
    }

    public function addMediaConversion(string $name): Conversion
    {
        return $this->mediaConversionDefs[] = new Conversion($name);
    }

    public function getMediaCollection(string $name): ?MediaCollection
    {
        if (!$this->mediaCollectionsRegistered) {
            $this->mediaCollectionsRegistered = true;
            $this->mediaCollectionDefs = [];
            $this->registerMediaCollections();
        }

        return $this->mediaCollectionDefs[$name] ?? null;
    }

    /**
     * Конверсии для файла: объявленные в registerMediaConversions() плюс конверсии его коллекции.
     *
     * @return list<Conversion>
     */
    public function getMediaConversions(?Media $media = null): array
    {
        $this->mediaConversionDefs = [];
        $this->registerMediaConversions($media);
        $all = $this->mediaConversionDefs;

        if ($media !== null) {
            $collection = $this->getMediaCollection($media->collection_name);

            if ($collection?->conversionsCallback !== null) {
                $this->mediaConversionDefs = [];
                ($collection->conversionsCallback)($media);

                foreach ($this->mediaConversionDefs as $conversion) {
                    $all[] = $conversion->performOnCollections($collection->name);
                }
            }
        }

        $this->mediaConversionDefs = [];

        return $all;
    }

    // ---------------------------------------------------------------- добавление

    /**
     * @param string|\SplFileInfo|\Neo\Information\Persistence\Storage\Contracts\UploadedFileContract $file
     *        путь на сервере (не пользовательский ввод!), SplFileInfo или загруженный файл
     */
    public function addMedia(mixed $file): FileAdder
    {
        return FileAdder::fromFile($this, $file);
    }

    public function addMediaFromString(string $contents, ?string $fileName = null): FileAdder
    {
        return FileAdder::fromString($this, $contents, $fileName);
    }

    /** @param resource $stream */
    public function addMediaFromStream($stream, ?string $fileName = null): FileAdder
    {
        return FileAdder::fromStream($this, $stream, $fileName);
    }

    public function addMediaFromBase64(string $base64, ?string $fileName = null): FileAdder
    {
        return FileAdder::fromBase64($this, $base64, $fileName);
    }

    /** Файл из HTTP-запроса: `$post->addMediaFromRequest($request, 'cover')->toMediaCollection('cover')`. */
    public function addMediaFromRequest(\Neo\Network\Http\Request $request, string $key): FileAdder
    {
        $file = $request->file($key);

        if (!$file instanceof \Neo\Information\Persistence\Storage\Contracts\UploadedFileContract) {
            throw new \Neo\Information\Media\Exceptions\MediaException("В запросе нет загруженного файла [{$key}].");
        }

        return FileAdder::fromFile($this, $file);
    }

    // ------------------------------------------------------------------ чтение

    /** Отношение «media» (запрос с ограничениями). Для eager loading объявите его атрибутом. */
    public function media(): Relation
    {
        return RelationFactory::make($this, new MorphManyDefinition(
            MediaManager::current()->modelClass(),
            'model',
            'media',
        ));
    }

    /**
     * Файлы коллекции по порядку (`order_column`, затем id).
     *
     * @param array<string, mixed>|Closure(Media): bool $filters массив: совпадение custom properties; Closure: своя проверка
     *
     * @return \Neo\Information\Collection\Collection<int, Media>
     */
    public function getMedia(string $collectionName = 'default', array|Closure $filters = []): mixed
    {
        $items = array_values(array_filter(
            $this->mediaItems(),
            static fn (Media $m): bool => $m->collection_name === $collectionName,
        ));

        if ($filters instanceof Closure) {
            $items = array_values(array_filter($items, $filters));
        } elseif ($filters !== []) {
            $items = array_values(array_filter($items, static function (Media $m) use ($filters): bool {
                foreach ($filters as $key => $value) {
                    if ($m->getCustomProperty((string) $key) !== $value) {
                        return false;
                    }
                }

                return true;
            }));
        }

        return (new (MediaManager::current()->modelClass())())->newCollection($items);
    }

    public function getFirstMedia(string $collectionName = 'default', array|Closure $filters = []): ?Media
    {
        return $this->getMedia($collectionName, $filters)->first();
    }

    public function getLastMedia(string $collectionName = 'default', array|Closure $filters = []): ?Media
    {
        return $this->getMedia($collectionName, $filters)->last();
    }

    public function hasMedia(string $collectionName = 'default', array|Closure $filters = []): bool
    {
        return $this->getFirstMedia($collectionName, $filters) !== null;
    }

    /** URL первого файла; нет файла: запасной URL коллекции, затем `media.fallback_url`, иначе пустая строка. */
    public function getFirstMediaUrl(string $collectionName = 'default', string $conversion = ''): string
    {
        $media = $this->getFirstMedia($collectionName);

        if ($media !== null) {
            return $media->getUrl($conversion);
        }

        return $this->getMediaCollection($collectionName)?->fallbackUrl($conversion)
            ?? (string) MediaManager::current()->config('fallback_url', '');
    }

    /** Локальный путь первого файла; нет файла: запасной путь коллекции или пустая строка. */
    public function getFirstMediaPath(string $collectionName = 'default', string $conversion = ''): string
    {
        $media = $this->getFirstMedia($collectionName);

        return $media !== null
            ? $media->getPath($conversion)
            : ($this->getMediaCollection($collectionName)?->fallbackPath($conversion) ?? '');
    }

    // ------------------------------------------------------------------ удаление

    /** Удалить файл (записью и файлами). Файл должен принадлежать этой модели, иначе `false`. */
    public function deleteMedia(int|Media $media): bool
    {
        $id = $media instanceof Media ? $media->getKey() : $media;
        $found = null;

        foreach ($this->mediaItems() as $item) {
            if ((string) $item->getKey() === (string) $id) {
                $found = $item;
                break;
            }
        }

        if ($found === null) {
            return false;
        }

        $deleted = $found->delete();
        $this->flushMediaCache();

        return $deleted;
    }

    /** Удалить все файлы коллекции. */
    public function clearMediaCollection(string $collectionName = 'default'): static
    {
        foreach ($this->getMedia($collectionName) as $media) {
            $media->delete();
        }

        return $this->flushMediaCache();
    }

    /**
     * Удалить все файлы коллекции, кроме перечисленных.
     *
     * @param iterable<Media>|Media $excluded
     */
    public function clearMediaCollectionExcept(string $collectionName = 'default', iterable|Media $excluded = []): static
    {
        $keep = [];

        foreach ($excluded instanceof Media ? [$excluded] : $excluded as $media) {
            $keep[(string) $media->getKey()] = true;
        }

        foreach ($this->getMedia($collectionName) as $media) {
            if (!isset($keep[(string) $media->getKey()])) {
                $media->delete();
            }
        }

        return $this->flushMediaCache();
    }

    /** Удалить вообще все файлы модели. */
    public function deleteAllMedia(): static
    {
        foreach ($this->mediaItems() as $media) {
            $media->delete();
        }

        return $this->flushMediaCache();
    }

    /** true = при удалении модели файлы остаются. Переопределите при необходимости. */
    public function shouldDeletePreservingMedia(): bool
    {
        return false;
    }

    // ---------------------------------------------------------------------- кеш

    /** Сбросить кеш: следующий getMedia() прочитает файлы заново. */
    public function flushMediaCache(): static
    {
        unset($this->media);

        return $this;
    }

    /**
     * Все файлы модели, один запрос на экземпляр (или готовая `media` из with('media')).
     *
     * @return list<Media>
     */
    private function mediaItems(): array
    {
        if (!$this->relationLoaded('media')) {
            $this->setRelation('media', $this->media()->get());
        }

        $loaded = $this->getRelation('media');
        $items = is_array($loaded) ? $loaded : (is_object($loaded) && method_exists($loaded, 'all') ? $loaded->all() : []);

        usort($items, static fn (Media $a, Media $b): int => [$a->order_column ?? PHP_INT_MAX, $a->getKey()] <=> [$b->order_column ?? PHP_INT_MAX, $b->getKey()]);

        return array_values($items);
    }
}
