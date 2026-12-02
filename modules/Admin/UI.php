<?php

declare(strict_types=1);

namespace Modules\Admin;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Пользовательская UI-директория админки (`admin.ui`, по умолчанию app/Admin/UI).
 *
 *     app/Admin/UI/Fields/*.blade.php    свои поля и замена базовых (одноимённый файл побеждает)
 *     app/Admin/UI/Widgets/*.blade.php   шаблоны виджетов
 *     app/Admin/UI/Menu/*.blade.php      меню и шапка (Menu, Toolbar, Node, Link, Language, Notifications)
 *     app/Admin/UI/Partials/*.blade.php  Panel, Tabs, RangeSwitch
 *     app/Admin/UI/Pages|Layout          страницы (Pages/Index …) и каркас (Layout.blade.php) тоже заменяются
 *
 * Имя файла сопоставляется без учёта регистра: `Text.blade.php` заменит `admin::fields.text`.
 * Сам список файлов кэшируется на процесс и пересобирается, когда меняется время изменения папки
 * раздела (добавили/убрали файл). Файлы во вложенных подпапках в долгоживущем процессе подхватываются после рестарта.
 */
final class UI
{
    /** Имя view-пространства, под которым UI-директория подключена к движку шаблонов. */
    public const NAMESPACE = 'admin-ui';

    /** @var array<string, array{mtime: int, files: array<string, string>}> */
    private static array $index = [];

    /** Корень UI-директории или null, если её нет. */
    public static function path(): ?string
    {
        $path = config('admin.ui');

        return is_string($path) && $path !== '' && is_dir($path) ? rtrim($path, '/\\') : null;
    }

    /** Поле: `admin::fields.text` -> `admin-ui::Fields.Text`, если в UI/Fields есть одноимённый файл. Свои поля: `'MyField'` или `'admin-ui::Fields.MyField'`. */
    public static function field(string $view): string
    {
        return self::resolve($view, 'Fields');
    }

    /** Виджет: `'TotalUsers'` -> UI/Widgets/TotalUsers.blade.php. Старая запись `admin.widgets.total-users` тоже работает. */
    public static function widget(string $view): string
    {
        return self::resolve($view, 'Widgets');
    }

    /** Часть каркаса (старое имя): то же, что view(). */
    public static function partial(string $view): string
    {
        return self::view($view);
    }

    /**
     * Любой шаблон каркаса: `admin::Menu.Toolbar` -> {admin.ui}/Menu/Toolbar.blade.php, если файл есть, иначе встроенный.
     * Регистр имён папок и файлов важен для людей, но поиск его не различает.
     */
    public static function view(string $view): string
    {
        if (!str_contains($view, '::')) {
            return $view;
        }

        [$namespace, $name] = explode('::', $view, 2);

        if ($namespace !== 'admin' || !str_contains($name, '.')) {
            return $view;
        }

        [$section, $rest] = explode('.', $name, 2);

        return self::find($section, $rest) ?? $view;
    }

    /** Похоже ли значение на ключ перевода (`admin.users.label`, `admin::ui.menu.system`), а не на обычный текст. */
    public static function isKey(string $text): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]+(::[A-Za-z0-9_-]+)?(\.[A-Za-z0-9_-]+)+$/', $text);
    }

    /**
     * Подпись из кода админки: обычный текст остаётся как есть, ключ перевода (`admin.users.label`) переводится
     * по текущему языку. Так названия ресурсов, групп, полей и подсказки пишутся один раз и живут в Lang/Ru|En|Ua.
     */
    public static function text(string $text): string
    {
        return self::isKey($text) ? (string) __($text) : $text;
    }

    public static function flush(): void
    {
        self::$index = [];
    }

    private static function resolve(string $view, string $section): string
    {
        $lower = strtolower($section);

        if (str_contains($view, '::')) {
            [$namespace, $name] = explode('::', $view, 2);

            # Чужое пространство имён (в том числе явный admin-ui::) не трогаем.
            if ($namespace !== 'admin' || !str_starts_with(strtolower($name), $lower . '.')) {
                return $view;
            }

            $name = substr($name, strlen($lower) + 1);
            $fallback = $view;
        } else {
            $name = $view;

            # Прежняя запись `admin.widgets.name` указывает на ту же папку.
            if (str_starts_with(strtolower($name), 'admin.' . $lower . '.')) {
                $name = substr($name, strlen($lower) + 7);
            }

            $fallback = $view;
        }

        $found = self::find($section, $name);

        return $found ?? $fallback;
    }

    private static function find(string $section, string $name): ?string
    {
        $root = self::path();

        if ($root === null) {
            return null;
        }

        $dir = self::sectionDir($root, $section);

        if ($dir === null) {
            return null;
        }

        $key = strtolower(str_replace('.', '/', $name));
        $relative = self::files($dir)[$key] ?? null;

        if ($relative === null) {
            return null;
        }

        # Реальные регистры папки и файла берём из файловой системы: на Linux они важны.
        return self::NAMESPACE . '::' . str_replace('/', '.', basename($dir) . '/' . $relative);
    }

    /** Папка раздела с любым регистром имени (Fields/fields). */
    private static function sectionDir(string $root, string $section): ?string
    {
        if (is_dir($root . '/' . $section)) {
            return $root . '/' . $section;
        }

        foreach (@scandir($root) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && strcasecmp($entry, $section) === 0 && is_dir($root . '/' . $entry)) {
                return $root . '/' . $entry;
            }
        }

        return null;
    }

    /**
     * Шаблоны папки: «имя в нижнем регистре без расширения» => реальный относительный путь без расширения.
     *
     * @return array<string, string>
     */
    private static function files(string $dir): array
    {
        $mtime = (int) @filemtime($dir);
        $cached = self::$index[$dir] ?? null;

        if ($cached !== null && $cached['mtime'] === $mtime) {
            return $cached['files'];
        }

        $extensions = (array) config('view.extensions', ['.blade.php']);
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));

            foreach ($extensions as $extension) {
                if (str_ends_with($relative, (string) $extension)) {
                    $relative = substr($relative, 0, -strlen((string) $extension));
                    $files[strtolower($relative)] = $relative;
                    break;
                }
            }
        }

        self::$index[$dir] = ['mtime' => $mtime, 'files' => $files];

        return $files;
    }
}
