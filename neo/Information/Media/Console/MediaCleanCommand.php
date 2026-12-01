<?php

declare(strict_types=1);

namespace Neo\Information\Media\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Support\DefaultPathGenerator;
use Neo\Information\Persistence\ORM\Model;

class MediaCleanCommand extends Command
{
    protected string $signature = 'media:clean
        {--dry-run : Только показать, что будет удалено}
        {--force : Не спрашивать подтверждение}';

    protected string $description = 'Удаляет записи media без владельца и каталоги-сироты на диске';

    public function handle(): int
    {
        $manager = MediaManager::current();
        $class = $manager->modelClass();

        $orphans = [];
        $missingFiles = [];

        foreach ($class::query()->orderBy('id')->get() as $media) {
            $owner = $media->model();

            if (!$owner instanceof Model) {
                $orphans[] = $media;
                continue;
            }

            if (!$media->disk()->exists($media->getDiskPath())) {
                $missingFiles[] = $media;
            }
        }

        $dirs = $this->orphanDirectories($manager, $class);

        $this->info('Записей без владельца: ' . count($orphans));
        $this->info('Записей без файла на диске: ' . count($missingFiles) . ' (не удаляются, проверьте вручную)');
        $this->info('Каталогов-сирот на диске: ' . count($dirs));

        foreach ($missingFiles as $media) {
            $this->warn("media #{$media->getKey()} ({$media->disk}): нет файла {$media->getDiskPath()}");
        }

        if ($orphans === [] && $dirs === []) {
            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        if (!$this->option('force') && !$this->confirm('Удалить найденное?')) {
            $this->warn('Отменено.');

            return self::FAILURE;
        }

        foreach ($orphans as $media) {
            $media->delete();
        }

        foreach ($dirs as [$disk, $dir]) {
            $manager->disk($disk)->deleteDirectory($dir);
        }

        $this->info('Очищено.');

        return self::SUCCESS;
    }

    /**
     * Каталоги вида `{prefix}{число}/` без записи в media. Работает только со стандартным генератором путей.
     *
     * @return list<array{0: string, 1: string}> [диск, каталог]
     */
    private function orphanDirectories(MediaManager $manager, string $class): array
    {
        $generator = $manager->pathGenerator();

        if ($generator::class !== DefaultPathGenerator::class) {
            $this->comment('Поиск каталогов-сирот работает только с DefaultPathGenerator, пропущен.');

            return [];
        }

        $prefix = trim((string) $manager->config('path_prefix', ''), '/');
        $known = array_map('strval', $class::query()->pluck('id'));
        $disks = array_unique(array_filter([$manager->defaultDisk(), $manager->configuredConversionsDisk()]));
        $result = [];

        foreach ($disks as $diskName) {
            $disk = $manager->disk($diskName);

            foreach ($disk->directories($prefix === '' ? null : $prefix) as $dir) {
                $name = basename($dir);

                if (ctype_digit($name) && !in_array($name, $known, true)) {
                    $result[] = [$diskName, $dir];
                }
            }
        }

        return $result;
    }
}
