<?php

declare(strict_types=1);

namespace Neo\Information\Media;

use Closure;
use LogicException;
use Neo\Foundation\Config\DotNotation;
use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Foundation\Runtime\Tasks\TaskDispatcher;
use Neo\Information\Media\Contracts\ImageGenerator;
use Neo\Information\Media\Contracts\PathGenerator;
use Neo\Information\Media\Models\Media;
use Neo\Information\Persistence\Storage\Contracts\DiskContract;
use Neo\Information\Persistence\Storage\Contracts\StorageManagerContract;
use ReflectionClass;

/**
 * Настройки и общие сервисы медиабиблиотеки: диски, генератор путей, генераторы картинок, события.
 * Не хранит состояния запроса, поэтому безопасен между корутинами Swoole.
 */
final class MediaManager
{
    private static ?self $override = null;

    private ?PathGenerator $paths = null;

    /** @var list<ImageGenerator>|null */
    private ?array $generators = null;

    /**
     * @param array<string, mixed>              $config  раздел `media`
     * @param (Closure(): ?TaskDispatcher)|null $tasks   ленивый доступ к фоновым задачам
     */
    public function __construct(
        private readonly StorageManagerContract $storage,
        private readonly array $config = [],
        private readonly ?Dispatcher $events = null,
        private readonly ?Closure $tasks = null,
    ) {}

    /** Менеджер приложения (из контейнера) или подставленный в тестах через use(). */
    public static function current(): self
    {
        return self::$override ?? kernel(self::class);
    }

    /** Для тестов: подменить менеджер (null = вернуть контейнерный). */
    public static function use(?self $manager): void
    {
        self::$override = $manager;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return DotNotation::get($this->config, $key, $default);
    }

    // -------------------------------------------------------------------- диски

    public function defaultDisk(): string
    {
        return (string) $this->config('disk', 'public');
    }

    /** Диск конверсий из конфига; null = тот же, что у оригинала записи. */
    public function configuredConversionsDisk(): ?string
    {
        $disk = $this->config('conversions_disk');

        return $disk === null || $disk === '' ? null : (string) $disk;
    }

    public function disk(?string $name = null): DiskContract
    {
        return $this->storage->disk($name ?? $this->defaultDisk());
    }

    public function storage(): StorageManagerContract
    {
        return $this->storage;
    }

    // ------------------------------------------------------------------- модель

    /** @return class-string<Media> */
    public function modelClass(): string
    {
        $class = (string) $this->config('model', Media::class);

        if (!is_a($class, Media::class, true)) {
            throw new LogicException("media.model [{$class}] должен наследовать " . Media::class . '.');
        }

        return $class;
    }

    // ------------------------------------------------------------------- лимиты

    public function maxFileSize(): ?int
    {
        $max = $this->config('max_file_size');

        return $max === null ? null : (int) $max;
    }

    /** @return list<string> */
    public function deniedMimeTypes(): array
    {
        return array_values(array_map('strtolower', (array) $this->config('denied_mime_types', [])));
    }

    /** @return list<string> */
    public function deniedExtensions(): array
    {
        return array_values(array_map('strtolower', (array) $this->config('denied_extensions', [])));
    }

    /** @return array{0: int, 1: int} */
    public function imageLimits(): array
    {
        return [
            (int) $this->config('image_limits.max_width', 10000),
            (int) $this->config('image_limits.max_height', 10000),
        ];
    }

    public function versionUrls(): bool
    {
        return (bool) $this->config('version_urls', false);
    }

    // -------------------------------------------------------------------- пути

    public function pathGenerator(): PathGenerator
    {
        if ($this->paths !== null) {
            return $this->paths;
        }

        $class = (string) $this->config('path_generator', Support\DefaultPathGenerator::class);

        if (!is_a($class, PathGenerator::class, true)) {
            throw new LogicException("media.path_generator [{$class}] должен реализовывать " . PathGenerator::class . '.');
        }

        $takesPrefix = (new ReflectionClass($class))->getConstructor()?->getNumberOfParameters() > 0;

        return $this->paths = $takesPrefix
            ? new $class((string) $this->config('path_prefix', ''))
            : new $class();
    }

    // --------------------------------------------------------------- генераторы

    public function generatorFor(string $mime): ?ImageGenerator
    {
        $this->generators ??= array_map(static function (string $class): ImageGenerator {
            if (!is_a($class, ImageGenerator::class, true)) {
                throw new LogicException("media.image_generators: [{$class}] должен реализовывать " . ImageGenerator::class . '.');
            }

            return new $class();
        }, array_values((array) $this->config('image_generators', [Support\GdImageGenerator::class])));

        foreach ($this->generators as $generator) {
            if ($generator->supports($mime)) {
                return $generator;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------- фон

    /** Конверсии по умолчанию уходят в фон. */
    public function queueByDefault(): bool
    {
        return (bool) $this->config('queue_conversions', false);
    }

    public function tasks(): ?TaskDispatcher
    {
        return $this->tasks === null ? null : ($this->tasks)();
    }

    public function dispatch(object $event): void
    {
        $this->events?->dispatch($event);
    }
}
