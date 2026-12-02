<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Storage\Commands;

use Neo\Foundation\Console\Commands\Command;
use function symlink;

class StorageLinkCommand extends Command
{
    protected string $signature = 'storage:link';
    protected string $description = 'Создаёт symlink стореджа в публичную директорию.';

    public function handle(): int
    {
        $windows = DIRECTORY_SEPARATOR === '\\' || config('app.os') === 'win';

        $links = config('storage.links', []);

        if (!is_array($links) || $links === []) {
            $this->warn('Список ссылок (storage::links) пуст.');

            return 0;
        }

        $hasError = false;

        foreach ($links as $from => $to) {
            if (!file_exists($from)) {
                $this->error("Исходный путь не существует: [{$from}]");
                $hasError = true;
                continue;
            }

            if (is_link($to) || ($windows && is_dir($to) && $this->isJunction($to))) {
                $currentTarget = (string) readlink($to);

                if ($this->samePath($currentTarget, $from)) {
                    $this->info("Симлинк уже существует и актуален: [{$to}] -> [{$from}]");
                    continue;
                }

                // Если симлинк ведёт не туда — пересоздаём
                if (!$this->removeLink($to, $windows)) {
                    $this->error("Не удалось удалить старый симлинк: [{$to}]");
                    $hasError = true;
                    continue;
                }
            } elseif (file_exists($to)) {
                $this->error("Целевой путь уже существует и не является симлинком: [{$to}]");
                $hasError = true;
                continue;
            }

            $parentDir = dirname($to);
            if (!is_dir($parentDir) && !@mkdir($parentDir, 0755, true) && !is_dir($parentDir)) {
                $this->error("Не удалось создать директорию для симлинка: [{$parentDir}]");
                $hasError = true;
                continue;
            }

            if ($this->link($from, $to, $windows)) {
                $this->info("Создан симлинк: [{$to}] -> [{$from}]");
            } else {
                $this->error("Не удалось создать симлинк: [{$to}] -> [{$from}]");
                $hasError = true;
            }
        }

        return $hasError ? 1 : 0;
    }

    /** Симлинк; на Windows — junction (`mklink /J`): работает для папок без прав администратора. */
    private function link(string $from, string $to, bool $windows): bool
    {
        if (!$windows) {
            return @symlink($from, $to);
        }

        if (!is_dir($from)) {
            return @symlink($from, $to);
        }

        $out = [];
        $code = 1;
        @exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $to)) . ' ' . escapeshellarg(str_replace('/', '\\', $from)) . ' 2>&1', $out, $code);

        return $code === 0 && is_dir($to);
    }

    private function removeLink(string $to, bool $windows): bool
    {
        # Junction на Windows удаляется как пустая папка (rmdir не трогает содержимое цели).
        return $windows && is_dir($to) ? @rmdir($to) : @unlink($to);
    }

    private function isJunction(string $path): bool
    {
        $target = @readlink($path);

        return $target !== false && $target !== '';
    }

    private function samePath(string $a, string $b): bool
    {
        # readlink() на Windows может вернуть путь с префиксом «\\?\»: приводим оба пути к одному виду.
        $norm = static fn (string $p): string => rtrim(preg_replace('~^//\?/~', '', str_replace('\\', '/', $p)) ?? $p, '/');

        return strcasecmp($norm($a), $norm($b)) === 0;
    }
}
