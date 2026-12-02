<?php

declare(strict_types=1);

namespace Modules\Admin\Console;

use Neo\Foundation\Console\Commands\Command;
use Modules\Admin\UI;

/**
 * php cli admin:publish [имя] [--force]
 *
 * Копирует шаблон каркаса или поля в UI-директорию приложения (admin.ui), где его можно править:
 * одноимённый файл там заменяет встроенный. Без имени — список доступного.
 *
 *     php cli admin:publish range-switch    -> app/Admin/UI/Partials/range-switch.blade.php
 *     php cli admin:publish boolean         -> app/Admin/UI/Fields/boolean.blade.php
 *     php cli admin:publish partials        -> все части каркаса (toolbar, sidebar, меню, период ...)
 *     php cli admin:publish lang            -> переводы интерфейса (Ru, En, Ua) в admin.lang, правятся и заменяют встроенные
 *     php cli admin:publish all             -> и части, и поля
 */
final class AdminPublishCommand extends Command
{
    protected string $signature = 'admin:publish {name? : Шаблон (toolbar, menu, language, rangeswitch, boolean ...), menu, partials, fields, lang или all} {--F|force : Перезаписать существующие файлы}';

    protected string $description = 'Копирует шаблоны админки в UI-директорию для правки';

    public function handle(): int
    {
        $sources = $this->sources();
        $name = $this->argument('name');

        if ($name === null || $name === '') {
            $this->info('Доступно (php cli admin:publish <имя>):');

            foreach ($sources as $section => $files) {
                $this->line('  ' . $section . ': ' . implode(', ', array_keys($files)));
            }

            $this->line('  lang: переводы интерфейса (Ru, En, Ua)');
            $this->line('  группы: menu, partials, fields, all');

            return self::SUCCESS;
        }

        $name = strtolower((string) $name);

        if ($name === 'lang') {
            return $this->publishLang();
        }

        $queue = [];

        foreach ($sources as $section => $files) {
            if ($name === 'all' || $name === $section) {
                foreach ($files as $stem => $path) {
                    $queue[] = [$section, $stem, $path];
                }
            } elseif (isset($files[$name])) {
                $queue[] = [$section, $name, $files[$name]];
            }
        }

        if ($queue === []) {
            $this->error("Шаблон «{$name}» не найден. Список: php cli admin:publish");

            return self::FAILURE;
        }

        $root = UI::path() ?? rtrim((string) config('admin.ui'), '/\\');

        if ($root === '') {
            $this->error('Не задан admin.ui в конфиге админки.');

            return self::FAILURE;
        }

        $done = 0;

        foreach ($queue as [$section, $stem, $source]) {
            $dir = $root . '/' . ucfirst($section);
            $target = $dir . '/' . basename($source);

            if (is_file($target) && !$this->option('force')) {
                $this->warn("Пропущен (уже есть): {$target}. Перезаписать: --force");
                continue;
            }

            is_dir($dir) || mkdir($dir, 0775, true);
            if (copy($source, $target)) {
                $done++;
                $this->info("Создан: {$target}");
            }
        }

        UI::flush();
        $this->line("Готово: {$done}.");

        return self::SUCCESS;
    }

    private function publishLang(): int
    {
        $target = (string) config('admin.lang');

        if ($target === '') {
            $this->error('Не задан admin.lang в конфиге админки.');

            return self::FAILURE;
        }

        $done = 0;

        foreach (glob(dirname(__DIR__) . '/Lang/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $to = rtrim($target, '/\\') . '/' . basename($dir);
            is_dir($to) || mkdir($to, 0775, true);

            foreach (glob($dir . '/*.php') ?: [] as $file) {
                $path = $to . '/' . basename($file);

                if (is_file($path) && !$this->option('force')) {
                    $this->warn("Пропущен (уже есть): {$path}. Перезаписать: --force");
                    continue;
                }

                copy($file, $path) && $done++;
                $this->info("Создан: {$path}");
            }
        }

        $this->line("Готово: {$done}. Теперь эти файлы заменяют встроенные переводы целиком; перезапустите сервер.");

        return self::SUCCESS;
    }

    /** @return array<string, array<string, string>> раздел => [имя файла без расширения => путь] */
    private function sources(): array
    {
        $out = [];

        foreach (['Menu', 'Partials', 'Fields'] as $section) {
            foreach (glob(dirname(__DIR__) . '/Views/' . $section . '/*.blade.php') ?: [] as $file) {
                $out[strtolower($section)][strtolower(basename($file, '.blade.php'))] = $file;
            }
        }

        return $out;
    }
}
