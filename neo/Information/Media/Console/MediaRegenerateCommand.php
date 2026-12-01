<?php

declare(strict_types=1);

namespace Neo\Information\Media\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Media\Conversions\ConversionRunner;
use Neo\Information\Media\MediaManager;

class MediaRegenerateCommand extends Command
{
    protected string $signature = 'media:regenerate
        {--model= : Только файлы этой модели-владельца (класс)}
        {--collection= : Только эта коллекция}
        {--conversion= : Только эти конверсии, через запятую}
        {--ids= : Только эти id записей media, через запятую}
        {--only-missing : Только те конверсии, которых ещё нет}';

    protected string $description = 'Пересоздаёт конверсии файлов (после смены описания конверсий)';

    public function handle(): int
    {
        $manager = MediaManager::current();
        $class = $manager->modelClass();
        $runner = new ConversionRunner($manager);

        $query = $class::query();

        if (($model = $this->option('model')) !== null && $model !== '') {
            $query->where('model_type', '=', ltrim((string) $model, '\\'));
        }

        if (($collection = $this->option('collection')) !== null && $collection !== '') {
            $query->where('collection_name', '=', (string) $collection);
        }

        if (($ids = $this->option('ids')) !== null && $ids !== '') {
            $query->whereIn('id', array_values(array_filter(array_map('trim', explode(',', (string) $ids)), 'strlen')));
        }

        $only = ($names = $this->option('conversion')) !== null && $names !== ''
            ? array_values(array_filter(array_map('trim', explode(',', (string) $names)), 'strlen'))
            : null;

        $done = 0;
        $failed = 0;

        foreach ($query->orderBy('id')->get() as $media) {
            $conversions = $runner->resolve($media, $only);

            if ($this->option('only-missing')) {
                $conversions = array_values(array_filter($conversions, static fn ($c): bool => !$media->hasGeneratedConversion($c->name)));
            }

            foreach ($runner->perform($media, $conversions) as $name => $ok) {
                $ok ? $done++ : $failed++;
                $ok || $this->warn("media #{$media->getKey()}: конверсия [{$name}] не получилась.");
            }
        }

        $this->info("Готово: {$done} конверсий, ошибок: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
