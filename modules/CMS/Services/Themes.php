<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use InvalidArgumentException;
use Modules\CMS\Models\Page;
use Modules\CMS\Support\Slugger;

/**
 * Тема сайта: папка src/UI/Themes/{Тема} (хедер, футер и прочие блоки в Layout, страницы в Pages, свой Post и т.д.).
 * Имена Blade-файлов всегда с заглавной буквы. Через пространство имён view `theme::` шаблоны активной темы доступны
 * как theme::Layout.Header, theme::Pages.About. Тема может заменить вывод записи, положив рядом свой Post.blade.php.
 */
final class Themes
{
    /** Максимальный размер Blade-файла страницы, байт. */
    public const MAX_BYTES = 1_048_576;

    /**
     * Установленные темы: папки в src/UI/Themes, имя с заглавной буквы.
     *
     * @return list<string>
     */
    public static function installed(): array
    {
        $out = [];

        foreach (glob(rtrim((string) config('cms.theme.path'), '/\\') . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            preg_match('/^[A-Z][A-Za-z0-9_-]*$/', $name) === 1 && $out[] = $name;
        }

        sort($out);

        return $out;
    }

    /** Тема, выбранная в «Внешний вид → Тема»; если её папки нет, тема из config (по умолчанию Minimalism). Вызывается при загрузке модуля. */
    public static function selected(): string
    {
        $chosen = (string) Settings::get('theme.active', '');
        $installed = self::installed();

        if ($chosen !== '' && in_array($chosen, $installed, true)) {
            return $chosen;
        }

        $fallback = (string) config('cms.theme.active', 'Minimalism');

        return in_array($fallback, $installed, true) || $installed === [] ? $fallback : $installed[0];
    }

    public static function active(): string
    {
        return (string) config('cms.theme.active', 'Minimalism');
    }

    /** Папка активной темы. */
    public static function path(?string $theme = null): string
    {
        return rtrim((string) config('cms.theme.path'), '/\\') . DIRECTORY_SEPARATOR . ($theme ?? self::active());
    }

    /** Папка страниц активной темы. */
    public static function pagesDir(): string
    {
        return self::path() . DIRECTORY_SEPARATOR . trim((string) config('cms.page.directory', 'Pages'), '/\\');
    }

    /** Корректное ли имя шаблона: с заглавной буквы, латиница и цифры. */
    public static function validTemplate(string $name): bool
    {
        return preg_match('/^[A-Z][A-Za-z0-9]{0,99}$/', $name) === 1;
    }

    /** Полный путь Blade-файла страницы. Имя проверяется: выйти за папку страниц нельзя. */
    public static function file(string $template): string
    {
        if (!self::validTemplate($template)) {
            throw new InvalidArgumentException("Недопустимое имя шаблона «{$template}».");
        }

        return self::pagesDir() . DIRECTORY_SEPARATOR . $template . '.blade.php';
    }

    /** Имя view страницы: theme::Pages.About. */
    public static function viewName(string $template): string
    {
        return 'theme::' . trim((string) config('cms.page.directory', 'Pages'), '/\\') . '.' . $template;
    }

    public static function exists(string $template): bool
    {
        return self::validTemplate($template) && is_file(self::file($template));
    }

    public static function read(string $template): ?string
    {
        if (!self::exists($template)) {
            return null;
        }

        $content = file_get_contents(self::file($template));

        return $content === false ? null : $content;
    }

    /** Записывает Blade-файл страницы (см. writeFile). */
    public static function write(string $template, string $content): void
    {
        self::writeFile(self::file($template), $content);
    }

    /** Папка записей внутри темы (config cms.post.directory, по умолчанию Blog). */
    public static function postDir(): string
    {
        return self::path() . DIRECTORY_SEPARATOR . trim((string) config('cms.post.directory', 'Blog'), '/\\');
    }

    /** Blade-файл записей темы: Blog/Post.blade.php. Один на все записи. */
    public static function postFile(): string
    {
        return self::postDir() . DIRECTORY_SEPARATOR . trim((string) config('cms.post.template', 'Post'), '/\\') . '.blade.php';
    }

    /** Содержимое Blade-файла записей или null, если тема его не содержит (тогда работает встроенный cms::Post). */
    public static function readPost(): ?string
    {
        $content = is_file(self::postFile()) ? file_get_contents(self::postFile()) : false;

        return $content === false ? null : $content;
    }

    public static function writePost(string $content): void
    {
        self::writeFile(self::postFile(), $content);
    }

    /** Заготовка Blade-файла записей (config cms.post.stub): с неё начинается «Прототип» записи, пока файла в теме нет. */
    public static function postStub(): string
    {
        return (string) config('cms.post.stub', '');
    }

    /** view записей: theme::Blog.Post, если файл есть в теме, иначе встроенный cms::Post. */
    public static function postView(): string
    {
        return is_file(self::postFile())
            ? 'theme::' . trim((string) config('cms.post.directory', 'Blog'), '/\\') . '.' . trim((string) config('cms.post.template', 'Post'), '/\\')
            : 'cms::Post';
    }

    /** view ленты записей (главная, архивы): theme::Blog.Index, если файл есть в теме, иначе встроенный cms::Index. */
    public static function indexView(): string
    {
        $dir = trim((string) config('cms.post.directory', 'Blog'), '/\\');

        return is_file(self::postDir() . DIRECTORY_SEPARATOR . 'Index.blade.php') ? 'theme::' . $dir . '.Index' : 'cms::Index';
    }

    /** view страницы 404: theme::Layout.NotFound или встроенный cms::NotFound. */
    public static function notFoundView(): string
    {
        return is_file(self::path() . DIRECTORY_SEPARATOR . 'Layout' . DIRECTORY_SEPARATOR . 'NotFound.blade.php') ? 'theme::Layout.NotFound' : 'cms::NotFound';
    }

    /** Записывает файл атомарно (временный файл и rename) и сбрасывает кэш скомпилированных шаблонов. */
    public static function writeFile(string $file, string $content): void
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Blade-файл слишком большой.');
        }

        $dir = dirname($file);

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Не удалось создать папку «{$dir}».");
        }

        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($tmp, $content) === false || !rename($tmp, $file)) {
            @unlink($tmp);

            throw new \RuntimeException("Не удалось записать «{$file}».");
        }

        self::flushViews();
    }

    /** Содержимое нового Blade-файла (config cms.page.stub): хедер и футер подключаются автоматически. */
    public static function stub(): string
    {
        return (string) config('cms.page.stub', '');
    }

    /**
     * Создаёт Blade-файл страницы из заготовки, если его ещё нет (до первого сохранения файл можно было править «с чистого листа»).
     * Возвращает true, если файл создан.
     */
    public static function ensure(string $template): bool
    {
        if (self::exists($template)) {
            return false;
        }

        self::write($template, self::stub());

        return true;
    }

    /** Свободное имя шаблона из заголовка: «О нас» → ONas, при занятости ONas2. */
    public static function nameFor(string $title, ?Page $except = null): string
    {
        $base = '';

        foreach (explode('-', Slugger::slug($title, 60)) as $part) {
            $base .= ucfirst($part);
        }

        $base = preg_replace('/[^A-Za-z0-9]/', '', $base) ?: 'Page';
        $base = ctype_alpha($base[0]) ? $base : 'P' . $base;
        $base = ucfirst($base);

        $name = $base;

        for ($i = 2; self::taken($name, $except); $i++) {
            $name = $base . $i;
        }

        return $name;
    }

    private static function taken(string $name, ?Page $except): bool
    {
        if (is_file(self::pagesDir() . DIRECTORY_SEPARATOR . $name . '.blade.php')) {
            return true;
        }

        $page = Page::query()->where('template', $name)->first();

        return $page instanceof Page && ($except === null || (int) $page->getKey() !== (int) $except->getKey());
    }

    private static function flushViews(): void
    {
        try {
            kernel(\Neo\Presentation\View\ViewManager::class)->flush();
        } catch (\Throwable) {
            # Кэш шаблонов выключен или менеджер недоступен: рендер сам перечитает файл.
        }
    }
}
