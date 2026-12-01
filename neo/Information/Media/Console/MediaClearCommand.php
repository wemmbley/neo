<?php

declare(strict_types=1);

namespace Neo\Information\Media\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Media\MediaManager;

class MediaClearCommand extends Command
{
    protected string $signature = 'media:clear
        {model : Класс модели-владельца}
        {collection? : Коллекция (по умолчанию все)}
        {--force : Не спрашивать подтверждение}';

    protected string $description = 'Удаляет все файлы модели (или одной коллекции) вместе с записями';

    public function handle(): int
    {
        $class = MediaManager::current()->modelClass();
        $model = ltrim((string) $this->argument('model'), '\\');

        $query = $class::query()->where('model_type', '=', $model);

        if (($collection = $this->argument('collection')) !== null && $collection !== '') {
            $query->where('collection_name', '=', (string) $collection);
        }

        $items = $query->get();
        $count = count($items);

        if ($count === 0) {
            $this->info('Нечего удалять.');

            return self::SUCCESS;
        }

        if (!$this->option('force') && !$this->confirm("Удалить файлов: {$count}?")) {
            $this->warn('Отменено.');

            return self::FAILURE;
        }

        foreach ($items as $media) {
            $media->delete();
        }

        $this->info("Удалено: {$count}.");

        return self::SUCCESS;
    }
}
