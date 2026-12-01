<?php

declare(strict_types=1);

namespace Neo\Information\Media\Collections;

use Closure;
use Neo\Information\Media\Conversions\Conversion;
use Neo\Information\Media\Models\Media;

/**
 * Описание коллекции файлов модели: правила приёма, диск, единственный файл, запасная картинка.
 *
 *   $this->addMediaCollection('avatar')
 *       ->singleFile()
 *       ->acceptsMimeTypes(['image/jpeg', 'image/png'])
 *       ->useFallbackUrl('/img/no-avatar.png');
 */
final class MediaCollection
{
    public ?string $diskName = null;
    public ?string $conversionsDiskName = null;
    public bool $singleFile = false;
    public ?int $onlyKeepLatest = null;
    public ?int $maxFileSize = null;

    /** @var list<string> */
    public array $acceptedMimeTypes = [];

    public ?Closure $acceptsFile = null;

    /** @var array<string, string> конверсия ('' = оригинал) => url */
    private array $fallbackUrls = [];

    /** @var array<string, string> конверсия ('' = оригинал) => путь */
    private array $fallbackPaths = [];

    /** @var (Closure(Media): void)|null */
    public ?Closure $conversionsCallback = null;

    public function __construct(public readonly string $name) {}

    /** Хранить в коллекции один файл: новый заменяет прежний. */
    public function singleFile(): static
    {
        $this->singleFile = true;

        return $this;
    }

    /** Оставлять только $count последних файлов (старые удаляются после добавления нового). */
    public function onlyKeepLatest(int $count): static
    {
        $this->onlyKeepLatest = max(1, $count);

        return $this;
    }

    /** Разрешённые mime-типы по СОДЕРЖИМОМУ. Поддерживается `image/*`. */
    public function acceptsMimeTypes(array $mimeTypes): static
    {
        $this->acceptedMimeTypes = array_values(array_map('strtolower', $mimeTypes));

        return $this;
    }

    /** Своя проверка: `fn (string $path, string $mime, int $size): bool`. */
    public function acceptsFile(Closure $callback): static
    {
        $this->acceptsFile = $callback;

        return $this;
    }

    public function maxFileSize(int $bytes): static
    {
        $this->maxFileSize = $bytes;

        return $this;
    }

    public function useDisk(string $disk): static
    {
        $this->diskName = $disk;

        return $this;
    }

    public function storeConversionsOnDisk(string $disk): static
    {
        $this->conversionsDiskName = $disk;

        return $this;
    }

    public function useFallbackUrl(string $url, string $conversion = ''): static
    {
        $this->fallbackUrls[$conversion] = $url;

        return $this;
    }

    public function useFallbackPath(string $path, string $conversion = ''): static
    {
        $this->fallbackPaths[$conversion] = $path;

        return $this;
    }

    /**
     * Конверсии только для этой коллекции:
     * `->registerMediaConversions(fn (Media $m) => $this->addMediaConversion('thumb')->width(120))`.
     * Конверсии при этом объявляются через `$this->addMediaConversion()` модели.
     */
    public function registerMediaConversions(Closure $callback): static
    {
        $this->conversionsCallback = $callback;

        return $this;
    }

    public function fallbackUrl(string $conversion = ''): ?string
    {
        return $this->fallbackUrls[$conversion] ?? $this->fallbackUrls[''] ?? null;
    }

    public function fallbackPath(string $conversion = ''): ?string
    {
        return $this->fallbackPaths[$conversion] ?? $this->fallbackPaths[''] ?? null;
    }

    /** Подходит ли mime под acceptsMimeTypes (пустой список = любой). */
    public function acceptsMime(string $mime): bool
    {
        if ($this->acceptedMimeTypes === []) {
            return true;
        }

        $mime = strtolower($mime);

        foreach ($this->acceptedMimeTypes as $allowed) {
            if ($allowed === $mime || (str_ends_with($allowed, '/*') && str_starts_with($mime, substr($allowed, 0, -1)))) {
                return true;
            }
        }

        return false;
    }
}
