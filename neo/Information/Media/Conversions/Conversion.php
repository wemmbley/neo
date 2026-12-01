<?php

declare(strict_types=1);

namespace Neo\Information\Media\Conversions;

use Closure;
use Neo\Information\Media\Exceptions\InvalidConversion;
use Neo\Information\Media\Support\FileName;
use Neo\Information\Media\Support\MimeTypes;
use Neo\Information\Persistence\Storage\Domain\Image;

/**
 * Описание одной конверсии (производной картинки): `thumb`, `card`, `hero`.
 *
 *   $this->addMediaConversion('thumb')->cover(150, 150)->format('webp')->quality(80);
 *
 * Операции выполняются в том порядке, в котором объявлены. Поворот по EXIF
 * делается в начале сам (`withoutOrientation()` отключает).
 */
final class Conversion
{
    /** @var list<Closure(Image): Image> */
    private array $steps = [];

    private ?string $format = null;
    private ?int $quality = null;
    private bool $orientate = true;

    /** @var list<string> пусто = все коллекции */
    private array $collections = [];

    private ?bool $queued = null;

    public function __construct(public readonly string $name)
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $name) !== 1) {
            throw new InvalidConversion("Имя конверсии [{$name}] должно состоять из латиницы, цифр, «_» и «-» (до 64 символов).");
        }
    }

    // ------------------------------------------------------------------ операции

    /** Вписать в рамку с сохранением пропорций. Одну из сторон можно не задавать. */
    public function resize(?int $width, ?int $height): static
    {
        $this->steps[] = static fn (Image $i): Image => $i->resize($width, $height, true);

        return $this;
    }

    public function width(int $width): static
    {
        return $this->resize($width, null);
    }

    public function height(int $height): static
    {
        return $this->resize(null, $height);
    }

    /** Вписать в рамку $width x $height (то же, что resize с обеими сторонами). */
    public function fit(int $width, int $height): static
    {
        return $this->resize($width, $height);
    }

    /** Заполнить рамку целиком с обрезкой лишнего по центру. */
    public function cover(int $width, int $height): static
    {
        $this->steps[] = static fn (Image $i): Image => $i->cover($width, $height);

        return $this;
    }

    public function crop(int $width, int $height, int $x = 0, int $y = 0): static
    {
        $this->steps[] = static fn (Image $i): Image => $i->crop($width, $height, $x, $y);

        return $this;
    }

    /** Своя операция: `fn (Image $i) => $i->resize(800, null)`. Возвращённый Image заменяет текущий. */
    public function manipulate(Closure $callback): static
    {
        $this->steps[] = static function (Image $i) use ($callback): Image {
            $result = $callback($i);

            return $result instanceof Image ? $result : $i;
        };

        return $this;
    }

    /** `jpg`, `png` или `webp`. Без вызова формат остаётся исходным. */
    public function format(string $format): static
    {
        $format = strtolower($format);

        if (!in_array($format, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw InvalidConversion::unsupportedFormat($format);
        }

        $this->format = $format === 'jpeg' ? 'jpg' : $format;

        return $this;
    }

    /** Качество JPEG/WEBP, 1-100 (для PNG не действует). */
    public function quality(int $quality): static
    {
        $this->quality = max(1, min(100, $quality));

        return $this;
    }

    public function withoutOrientation(): static
    {
        $this->orientate = false;

        return $this;
    }

    // ---------------------------------------------------------------- выполнение

    /** Ограничить коллекциями: `performOnCollections('gallery', 'avatar')`. */
    public function performOnCollections(string ...$collections): static
    {
        $this->collections = array_values($collections);

        return $this;
    }

    /** Выполнять в фоне (TaskDispatcher), даже если `media.queue_conversions = false`. */
    public function queued(): static
    {
        $this->queued = true;

        return $this;
    }

    /** Выполнять сразу, даже если `media.queue_conversions = true`. */
    public function nonQueued(): static
    {
        $this->queued = false;

        return $this;
    }

    /** null = как в конфиге. */
    public function isQueued(): ?bool
    {
        return $this->queued;
    }

    public function shouldRunOn(string $collection): bool
    {
        return $this->collections === [] || in_array($collection, $this->collections, true);
    }

    /** Применить все операции и вернуть картинку, готовую к toString(). */
    public function apply(Image $image): Image
    {
        $this->orientate && $image->orientate();

        foreach ($this->steps as $step) {
            $image = $step($image);
        }

        $quality = $this->quality ?? 85;

        return match ($this->format) {
            'jpg' => $image->toJpeg($quality),
            'png' => $image->toPng(),
            'webp' => $image->toWebp($quality),
            default => $this->quality === null ? $image : $image->quality($this->quality),
        };
    }

    /** Имя файла конверсии: `photo.jpg` + `thumb` + image/webp = `photo-thumb.webp`. */
    public function fileName(string $originalFileName, string $resultMime): string
    {
        $stem = pathinfo($originalFileName, PATHINFO_FILENAME);
        $ext = MimeTypes::primaryExtension($resultMime) ?? strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));

        return FileName::stem($stem . '-' . $this->name) . '.' . $ext;
    }
}
