<?php

declare(strict_types=1);

namespace Neo\Information\Media\Conversions;

use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Events\ConversionCompleted;
use Neo\Information\Media\Events\ConversionFailed;
use Neo\Information\Media\Exceptions\MediaException;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Models\Media;
use Neo\Information\Media\Tasks\PerformConversionsTask;
use Neo\Information\Persistence\Storage\Domain\Image;
use Throwable;

/**
 * Строит конверсии файла: читает оригинал, применяет операции, пишет результат на диск конверсий.
 * Сбой одной конверсии не мешает остальным: он фиксируется в `generated_conversions` (false) и в событии.
 */
final class ConversionRunner
{
    public function __construct(private readonly MediaManager $manager) {}

    /**
     * Конверсии, подходящие файлу: объявленные моделью-владельцем для коллекции файла.
     *
     * @param list<string>|null $only только эти имена
     *
     * @return list<Conversion>
     */
    public function resolve(Media $media, ?array $only = null): array
    {
        $owner = $media->model();

        if (!$owner instanceof HasMedia) {
            return [];
        }

        $result = [];

        foreach ($owner->getMediaConversions($media) as $conversion) {
            if (!$conversion->shouldRunOn($media->collection_name)) {
                continue;
            }

            if ($only !== null && !in_array($conversion->name, $only, true)) {
                continue;
            }

            $result[$conversion->name] = $conversion;
        }

        return array_values($result);
    }

    /**
     * Выполнить конверсии файла: часть сразу, часть через TaskDispatcher (см. Conversion::queued()).
     *
     * @param list<string>|null $only
     */
    public function dispatch(Media $media, ?array $only = null): void
    {
        $conversions = $this->resolve($media, $only);

        if ($conversions === [] || !$this->canConvert($media)) {
            return;
        }

        $tasks = $this->manager->tasks();
        $sync = [];
        $async = [];

        foreach ($conversions as $conversion) {
            $queued = $conversion->isQueued() ?? $this->manager->queueByDefault();

            if ($queued && $tasks !== null) {
                $async[] = $conversion->name;
            } else {
                $sync[] = $conversion;
            }
        }

        if ($async !== []) {
            $tasks->dispatch(PerformConversionsTask::class, [
                'media_id' => $media->getKey(),
                'conversions' => $async,
            ]);
        }

        if ($sync !== []) {
            $this->perform($media, $sync);
        }
    }

    public function canConvert(Media $media): bool
    {
        return $media->mime_type !== null && $this->manager->generatorFor($media->mime_type) !== null;
    }

    /**
     * Выполнить перечисленные конверсии сейчас.
     *
     * @param list<Conversion> $conversions
     *
     * @return array<string, bool> имя => получилась ли
     */
    public function perform(Media $media, array $conversions): array
    {
        if ($conversions === [] || !$this->canConvert($media)) {
            return [];
        }

        $generator = $this->manager->generatorFor((string) $media->mime_type);
        $results = [];

        try {
            $base = $generator->generate($media->contents(), (string) $media->mime_type);
        } catch (Throwable $e) {
            foreach ($conversions as $conversion) {
                $this->fail($media, $conversion, $e);
                $results[$conversion->name] = false;
            }

            $media->save();

            return $results;
        }

        [$maxWidth, $maxHeight] = $this->manager->imageLimits();
        $target = $media->conversionsDisk();
        $directory = $media->getConversionsDirectory();

        foreach ($conversions as $conversion) {
            try {
                $image = Image::fromString($base)->validate($maxWidth, $maxHeight);
                $image = $conversion->apply($image);
                $bytes = $image->toString();
                $fileName = $conversion->fileName($media->file_name, $image->mimeType());

                if (!$target->put($directory . $fileName, $bytes, ['overwrite' => true])) {
                    throw new MediaException("Не удалось записать файл конверсии [{$directory}{$fileName}].");
                }

                $previous = $media->generated_conversions[$conversion->name] ?? null;

                if (is_string($previous) && $previous !== $fileName) {
                    $target->delete($directory . $previous);
                }

                $media->markConversion($conversion->name, $fileName);
                $results[$conversion->name] = true;
                $this->manager->dispatch(new ConversionCompleted($media, $conversion->name, $fileName));
            } catch (Throwable $e) {
                $this->fail($media, $conversion, $e);
                $results[$conversion->name] = false;
            }
        }

        $media->save();

        return $results;
    }

    private function fail(Media $media, Conversion $conversion, Throwable $e): void
    {
        $media->markConversion($conversion->name, false);
        $this->manager->dispatch(new ConversionFailed($media, $conversion->name, $e));
    }
}
