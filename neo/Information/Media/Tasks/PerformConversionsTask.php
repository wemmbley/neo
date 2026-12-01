<?php

declare(strict_types=1);

namespace Neo\Information\Media\Tasks;

use Neo\Foundation\Runtime\Tasks\Task;
use Neo\Information\Media\Conversions\ConversionRunner;
use Neo\Information\Media\MediaManager;

/**
 * Фоновое выполнение конверсий. Payload: `media_id`, `conversions` (список имён).
 * Если записи уже нет (удалили до запуска задачи), задача тихо завершается.
 */
final class PerformConversionsTask implements Task
{
    public function __construct(private readonly MediaManager $manager) {}

    public function handle(array $payload): void
    {
        $class = $this->manager->modelClass();
        $media = $class::find($payload['media_id'] ?? 0);

        if ($media === null) {
            return;
        }

        $runner = new ConversionRunner($this->manager);
        $names = array_values(array_map('strval', (array) ($payload['conversions'] ?? [])));

        $runner->perform($media, $runner->resolve($media, $names));
    }
}
